<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier', 'manager']);

$page_title = 'Top Up Loan';

$loanId = (int)($_GET['loan_id'] ?? 0);
$loan = LoanService::getLoan($loanId);
if (!$loan || $loan['status'] !== 'active') {
    flash('error', 'Loan not found or not active.');
    redirect('loans.php');
}

$customer = $conn->query("SELECT first_name, middle_name, last_name, phone_number FROM customers WHERE customer_id = " . (int)$loan['customer_id'])->fetch_assoc();
$product  = $conn->query("SELECT product_id, product_name, processing_fee_type, processing_fee_value, insurance_fee_type, insurance_fee_value FROM loan_products WHERE product_id = " . (int)$loan['product_id'])->fetch_assoc();
$schedule = LoanService::getSchedule($loanId);
$paidRows = array_values(array_filter($schedule, fn($r) => $r['status'] === 'paid'));
$unpaidRows = array_values(array_filter($schedule, fn($r) => $r['status'] !== 'paid'));
$remainingMonths = count($unpaidRows);
$remainingPrincipal = array_sum(array_map(fn($r) => (float)$r['principal_due'] - (float)$r['principal_paid'], $unpaidRows));
$outstanding = LoanService::outstanding($loanId);

/* fee helpers */
$procFeeOf = fn(float $p) => $product && $product['processing_fee_type'] === 'percentage'
    ? round($p * (float)$product['processing_fee_value'] / 100, 2)
    : (float)($product['processing_fee_value'] ?? 0);
$insFeeOf = fn(float $p) => $product && $product['insurance_fee_type'] === 'percentage'
    ? round($p * (float)$product['insurance_fee_value'] / 100, 2)
    : (float)($product['insurance_fee_value'] ?? 0);

/* preview from ?amount=&added_term= */
$preview = null;
$previewTopup = (float)($_GET['amount'] ?? 0);
$previewAdded = (int)($_GET['added_term'] ?? 0);
if ($previewTopup > 0 && $previewAdded > 0) {
    $newTerm = $remainingMonths + $previewAdded;
    $newPrincipal = round($remainingPrincipal + $previewTopup, 2);
    $preview = [
        'new_principal' => $newPrincipal,
        'new_term'      => $newTerm,
        'proc_fee'      => $procFeeOf($previewTopup),
        'ins_fee'       => $insFeeOf($previewTopup),
        'net'           => round($previewTopup - $procFeeOf($previewTopup) - $insFeeOf($previewTopup), 2),
        'rows'          => LoanCalculator::schedule($newPrincipal, (float)$loan['interest_rate'], $newTerm, $loan['interest_method'], 'monthly', date('Y-m-d')),
    ];
}

/* —— POST: confirm top-up ——————————————————————————————————————— */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $topup = (float)$_POST['topup_amount'];
    $addedTerm = (int)$_POST['added_term'];
    $rate = (float)$_POST['interest_rate'];
    $method = $_POST['interest_method'] ?? $loan['interest_method'];
    if (!in_array($method, ['flat', 'declining', 'discount'], true)) $method = 'declining';
    $startDate = $_POST['start_date'] ?: date('Y-m-d');

    $procFee = $procFeeOf($topup);
    $insFee = $insFeeOf($topup);
    $net = round($topup - $procFee - $insFee, 2);

    if ($topup <= 0 || $addedTerm <= 0) {
        flash('error', 'Top-up amount and added term must be greater than zero.');
        redirect('top-up-loan.php?loan_id=' . $loanId);
    }
    if ($net < 0) {
        flash('error', 'Fees exceed the top-up amount.');
        redirect('top-up-loan.php?loan_id=' . $loanId);
    }

    $conn->begin_transaction();
    try {
        $creatorId = currentUserId();
        $result = LoanService::topUp($loanId, $topup, $rate, $method, $addedTerm, $startDate);

        /* ledger entry */
        $stmt = $conn->prepare(
            "INSERT INTO loan_topups (loan_id, topup_amount, previous_balance, new_principal,
                new_term_months, new_end_date, interest_rate, processing_fee, insurance_fee, net_disbursed, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param('idddisddddi', $loanId, $topup, $remainingPrincipal, $result['new_principal'],
            $result['new_term'], $result['new_end_date'], $rate, $procFee, $insFee, $net, $creatorId);
        $stmt->execute();

        /* income: processing + insurance fees on the top-up */
        $customerRow = $customer;
        $fees = [
            ['INC-FEES',      'Processing Fees', $procFee, 'Top-up processing fee'],
            ['INC-INSURANCE', 'Insurance Fees',  $insFee,  'Top-up insurance fee'],
        ];
        foreach ($fees as [$code, $name, $val, $desc]) {
            if ($val <= 0) continue;
            $conn->query("INSERT INTO income_categories (category_code, category_name, is_active)
                          VALUES ('$code', '$name', 1)
                          ON DUPLICATE KEY UPDATE category_name = VALUES(category_name)");
            $cat = $conn->query("SELECT category_id FROM income_categories WHERE category_code = '$code'")->fetch_assoc();
            $incomeCode = 'INC-TOPUP-' . $loanId . '-' . rand(100, 999);
            $ref = 'TOPUP-' . $loanId . '-' . rand(100, 999);
            $catId = (int)$cat['category_id'];
            $receivedFrom = trim(($customerRow['first_name'] ?? '') . ' ' . ($customerRow['last_name'] ?? ''));
            $receivedFirst = $customerRow['first_name'] ?? '';
            $receivedLast = $customerRow['last_name'] ?? '';
            $feeCustomerId = (int)$loan['customer_id'];
            $feeCreator = currentUserId();
            $stmt = $conn->prepare(
                "INSERT INTO income (income_code, category_id, income_date, amount, description, payment_method,
                    reference_number, received_from, received_first_name, received_last_name, loan_id, customer_id, status, created_by)
                 VALUES (?, ?, ?, ?, ?, 'loan_repayment', ?, ?, ?, ?, ?, ?, 'verified', ?)"
            );
            $stmt->bind_param('sisdsssssiii', $incomeCode, $catId, $startDate, $val, $desc,
                $ref, $receivedFrom, $receivedFirst, $receivedLast,
                $loanId, $feeCustomerId, $feeCreator);
            $stmt->execute();
        }

        $conn->commit();

        logAudit(currentUserId(), 'TOP_UP_LOAN', 'loans', $loanId, null, [
            'topup' => $topup, 'net' => $net, 'new_principal' => $result['new_principal'],
            'new_term' => $result['new_term'], 'new_end_date' => $result['new_end_date'],
        ]);
        NotificationService::send((int)($loan['created_by'] ?? 0), 'Loan topped up',
            'Loan ' . $loan['loan_code'] . ' was topped up by ' . number_format($topup, 2) . '. New principal: ' . number_format($result['new_principal'], 2) . '.',
            'loan-details.php?id=' . $loanId);

        flash('success', 'Loan topped up — added ' . number_format($topup, 2) . ' (net payout ' . number_format($net, 2) . '). New principal ' . number_format($result['new_principal'], 2) . '.');
        redirect('loan-details.php?id=' . $loanId);
    } catch (Throwable $e) {
        $conn->rollback();
        flash('error', 'Top-up failed: ' . $e->getMessage());
        redirect('top-up-loan.php?loan_id=' . $loanId);
    }
}

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Top Up Loan — <?php echo Helpers::e($loan['loan_code']); ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="loans.php">Loans</a></li>
                <li class="breadcrumb-item"><a href="loan-details.php?id=<?php echo $loanId; ?>"><?php echo Helpers::e($loan['loan_code']); ?></a></li>
                <li class="breadcrumb-item active">Top Up</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-circle-info me-2" style="color:var(--accent-600);"></i>Current Position</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Customer</span><span class="v"><?php echo Helpers::e(trim(($customer['first_name'] ?? '') . ' ' . ($customer['middle_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''))); ?></span></div>
                <div class="kv"><span class="k">Product</span><span class="v"><?php echo Helpers::e($product['product_name'] ?? '—'); ?></span></div>
                <div class="kv"><span class="k">Original Principal</span><span class="v"><?php echo Helpers::money($loan['principal_amount']); ?></span></div>
                <div class="kv"><span class="k">Remaining Principal</span><span class="v fw-semibold"><?php echo Helpers::money($remainingPrincipal); ?></span></div>
                <div class="kv"><span class="k">Total Outstanding</span><span class="v" style="color:var(--amber);"><?php echo Helpers::money($outstanding); ?></span></div>
                <div class="kv"><span class="k">Installments Paid</span><span class="v"><?php echo count($paidRows); ?> / <?php echo count($schedule); ?></span></div>
                <div class="kv"><span class="k">Remaining Periods</span><span class="v"><?php echo $remainingMonths; ?> months</span></div>
                <div class="kv"><span class="k">Current Rate</span><span class="v"><?php echo rtrim(rtrim(number_format($loan['interest_rate'], 2), '0'), '.'); ?>% (<?php echo Helpers::e($loan['interest_method']); ?>)</span></div>
                <div class="kv"><span class="k">End Date</span><span class="v"><?php echo Helpers::dateFmt($loan['end_date']); ?></span></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-arrow-trend-up me-2" style="color:var(--accent-600);"></i>Confirm Top-Up</h6></div>
            <div class="card-body">
                <form method="get" action="top-up-loan.php" id="previewForm" class="mb-3">
                    <input type="hidden" name="loan_id" value="<?php echo $loanId; ?>">
                    <div class="mb-2">
                        <label class="form-label">Top-Up Amount (<?php echo Helpers::e(SettingsService::currency()); ?>) <span class="required-star">*</span></label>
                        <input type="number" class="form-control" name="amount" id="tAmount" step="0.01" min="1"
                               value="<?php echo $previewTopup ?: ''; ?>" placeholder="e.g. 500000" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Extend Term (months) <span class="required-star">*</span></label>
                        <input type="number" class="form-control" name="added_term" id="tTerm" step="1" min="1"
                               value="<?php echo $previewAdded ?: ''; ?>" placeholder="e.g. 6" required>
                    </div>
                    <button type="submit" class="btn btn-outline-primary w-100"><i class="fa-solid fa-eye me-1"></i>Preview Schedule</button>
                </form>

                <form method="post" data-confirm="Confirm this loan top-up? The remaining schedule will be rebuilt.">
                    <input type="hidden" name="topup_amount" value="<?php echo $previewTopup; ?>">
                    <input type="hidden" name="added_term" value="<?php echo $previewAdded; ?>">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Interest Rate (%)</label>
                            <input type="number" class="form-control" name="interest_rate" step="0.01" min="0" value="<?php echo $preview ? (float)$loan['interest_rate'] : ''; ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Interest Method</label>
                            <select class="form-select" name="interest_method">
                                <option value="declining" <?php echo $loan['interest_method'] === 'declining' ? 'selected' : ''; ?>>Declining Balance</option>
                                <option value="flat" <?php echo $loan['interest_method'] === 'flat' ? 'selected' : ''; ?>>Flat</option>
                                <option value="discount" <?php echo $loan['interest_method'] === 'discount' ? 'selected' : ''; ?>>Discount</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">New Schedule Start</label>
                            <input type="date" class="form-control" name="start_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <?php if ($preview): ?>
                        <div class="alert alert-info mt-3 py-2 px-3" style="font-size:.78rem;">
                            <div class="d-flex justify-content-between"><span>New Principal</span><strong><?php echo Helpers::money($preview['new_principal']); ?></strong></div>
                            <div class="d-flex justify-content-between"><span>Processing Fee</span><strong><?php echo Helpers::money($preview['proc_fee']); ?></strong></div>
                            <div class="d-flex justify-content-between"><span>Insurance Fee</span><strong><?php echo Helpers::money($preview['ins_fee']); ?></strong></div>
                            <div class="d-flex justify-content-between"><span>Net Payout</span><strong style="color:var(--accent-700);"><?php echo Helpers::money($preview['net']); ?></strong></div>
                            <div class="d-flex justify-content-between"><span>New Term</span><strong><?php echo $preview['new_term']; ?> months</strong></div>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning mt-3 mb-0 py-2 px-3" style="font-size:.75rem;">
                            <i class="fa-solid fa-circle-info me-1"></i>Enter the top-up amount and term, then click Preview to see the rebuilt schedule before confirming.
                        </div>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary w-100 mt-3" <?php echo $preview ? '' : 'disabled'; ?>>
                        <i class="fa-solid fa-arrow-trend-up me-1"></i>Confirm Top-Up
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card table-card">
            <div class="card-header">
                <h6 class="card-title"><i class="fa-solid fa-table-list me-2" style="color:var(--accent-600);"></i>New Repayment Schedule Preview</h6>
            </div>
            <div class="card-body">
                <?php if ($preview): ?>
                    <table class="table table-hover" data-datatable>
                        <thead>
                        <tr><th>#</th><th>Due Date</th><th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Total</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($preview['rows'] as $r): ?>
                            <tr>
                                <td><?php echo count($paidRows) + (int)$r['installment_number']; ?></td>
                                <td><?php echo Helpers::dateFmt($r['due_date']); ?></td>
                                <td class="text-end"><?php echo Helpers::money($r['principal_due']); ?></td>
                                <td class="text-end"><?php echo Helpers::money($r['interest_due']); ?></td>
                                <td class="text-end fw-semibold"><?php echo Helpers::money($r['total_due']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="fa-solid fa-table-list mb-3 d-block" style="font-size:2.4rem;color:var(--text-faint);"></i>
                        <p class="text-muted mb-0" style="font-size:.82rem;">Run a preview to see how the remaining balance + top-up will be rescheduled.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var amount = document.getElementById('tAmount');
    var term = document.getElementById('tTerm');
    var form = document.getElementById('previewForm');
    var hiddenAmt = document.querySelector('input[name="topup_amount"]');
    var hiddenTerm = document.querySelector('input[name="added_term"]');
    var confirmBtn = document.querySelector('form[data-confirm] button[type="submit"]');

    function sync() {
        hiddenAmt.value = amount.value;
        hiddenTerm.value = term.value;
        if (confirmBtn) {
            confirmBtn.disabled = !(parseFloat(amount.value) > 0 && parseInt(term.value, 10) > 0);
        }
    }
    amount.addEventListener('input', sync);
    term.addEventListener('input', sync);
    sync();
})();
</script>

<?php include 'includes/footer.php'; ?>