<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier']);

$page_title = 'Disburse Loan';

$applicationId = (int)($_GET['application_id'] ?? 0);
$stmt = $conn->prepare(
    "SELECT a.*, c.first_name AS c_first, c.middle_name AS c_middle, c.last_name AS c_last, c.phone_number,
            p.product_name, p.interest_method, p.processing_fee_type, p.processing_fee_value,
            p.insurance_fee_type, p.insurance_fee_value, p.repayment_frequency
     FROM loan_applications a
     JOIN customers c ON c.customer_id = a.customer_id
     JOIN loan_products p ON p.product_id = a.product_id
     WHERE a.application_id = ?"
);
$stmt->bind_param('i', $applicationId);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();

if (!$app || $app['status'] !== 'approved') {
    flash('error', 'Application not found or not approved.');
    redirect('loan-applications.php');
}

$existing = $conn->query("SELECT COUNT(*) AS c FROM loans WHERE application_id = $applicationId")->fetch_assoc();
if ($existing['c'] > 0) {
    flash('error', 'This application already has a loan.');
    redirect('loan-applications.php');
}

/* estimates */
$principal = (float)$app['amount_approved'] > 0 ? (float)$app['amount_approved'] : (float)$app['amount_requested'];
$procFee = $app['processing_fee_type'] === 'percentage'
    ? round($principal * (float)$app['processing_fee_value'] / 100, 2)
    : (float)$app['processing_fee_value'];
$insFee  = $app['insurance_fee_type'] === 'percentage'
    ? round($principal * (float)$app['insurance_fee_value'] / 100, 2)
    : (float)$app['insurance_fee_value'];
$netDisbursed = round($principal - $procFee - $insFee, 2);
$method = $app['interest_method'];
$preview = LoanCalculator::schedule((float)$app['amount_approved'] ?: (float)$app['amount_requested'],
    (float)$app['interest_rate'], (int)$app['term_months'], $method, 'monthly');

/* —— POST: confirm disbursement ———————————————————————————————— */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $principal  = (float)$_POST['principal'];
    $rate       = (float)$_POST['rate'];
    $term       = (int)$_POST['term'];
    $startDate  = $_POST['start_date'] ?: date('Y-m-d');
    $method     = $_POST['interest_method'] ?? 'declining';

    $procFee = $app['processing_fee_type'] === 'percentage'
        ? round($principal * (float)$app['processing_fee_value'] / 100, 2)
        : (float)$app['processing_fee_value'];
    $insFee  = $app['insurance_fee_type'] === 'percentage'
        ? round($principal * (float)$app['insurance_fee_value'] / 100, 2)
        : (float)$app['insurance_fee_value'];
    $net = round($principal - $procFee - $insFee, 2);

    $conn->begin_transaction();
    try {
        $loanCode = 'LN' . date('YmdHis') . rand(10, 99);
        $loanId = LoanService::createLoan([
            'loan_code'         => $loanCode,
            'application_id'    => $applicationId,
            'customer_id'       => (int)$app['customer_id'],
            'product_id'        => (int)$app['product_id'],
            'principal_amount'  => $principal,
            'interest_rate'     => $rate,
            'interest_method'   => $method,
            'term_months'       => $term,
            'start_date'        => $startDate,
            'disbursed_amount'  => $net,
            'created_by'        => currentUserId(),
        ]);

        if ($loanId <= 0) {
            throw new RuntimeException('Failed to create loan.');
        }

        $upd = $conn->prepare("UPDATE loan_applications SET status = 'disbursed' WHERE application_id = ?");
        $upd->bind_param('i', $applicationId);
        $upd->execute();

        /* income: processing + insurance fees */
        $customerRow = $conn->query("SELECT first_name, last_name FROM customers WHERE customer_id = " . (int)$app['customer_id'])->fetch_assoc();
        $fees = [
            ['INC-FEES',      'Processing Fees', $procFee, 'Loan processing fee'],
            ['INC-INSURANCE', 'Insurance Fees',  $insFee,  'Loan insurance fee'],
        ];
        foreach ($fees as [$code, $name, $val, $desc]) {
            if ($val <= 0) continue;
            $conn->query("INSERT INTO income_categories (category_code, category_name, is_active)
                          VALUES ('$code', '$name', 1)
                          ON DUPLICATE KEY UPDATE category_name = VALUES(category_name)");
            $cat = $conn->query("SELECT category_id FROM income_categories WHERE category_code = '$code'")->fetch_assoc();
            $incomeCode = 'INC-DISP-' . $loanId . '-' . rand(100, 999);
            $ref = 'DISP-' . $loanId . '-' . rand(100, 999);
            $catId = (int)$cat['category_id'];
            $stmt = $conn->prepare(
                "INSERT INTO income (income_code, category_id, income_date, amount, description, payment_method,
                    reference_number, received_from, received_first_name, received_last_name, loan_id, customer_id, status, created_by)
                 VALUES (?, ?, ?, ?, ?, 'loan_repayment', ?, ?, ?, ?, ?, ?, 'verified', ?)"
            );
            $receivedFrom = trim(($customerRow['first_name'] ?? '') . ' ' . ($customerRow['last_name'] ?? ''));
            $receivedFirst = $customerRow['first_name'] ?? '';
            $receivedLast = $customerRow['last_name'] ?? '';
            $feeCustomerId = (int)$app['customer_id'];
            $feeCreator = currentUserId();
            $stmt->bind_param('sisdsssssiii', $incomeCode, $catId, $startDate, $val, $desc,
                $ref, $receivedFrom, $receivedFirst, $receivedLast,
                $loanId, $feeCustomerId, $feeCreator);
            $stmt->execute();
        }

        $conn->commit();

        logAudit(currentUserId(), 'DISBURSE_LOAN', 'loans', $loanId, null, ['loan_code' => $loanCode, 'principal' => $principal, 'net' => $net]);
        NotificationService::send((int)$app['loan_officer_id'], 'Loan disbursed',
            'Loan ' . $loanCode . ' for ' . number_format($principal, 2) . ' was disbursed to ' . trim(($app['c_first']) . ' ' . ($app['c_last'])) . '.',
            'loan-details.php?id=' . $loanId);

        flash('success', 'Loan ' . $loanCode . ' disbursed — net payout ' . number_format($net, 2) . ' after fees.');
        redirect('loan-details.php?id=' . $loanId);
    } catch (Throwable $e) {
        $conn->rollback();
        flash('error', 'Disbursement failed: ' . $e->getMessage());
        redirect('disburse-loan.php?application_id=' . $applicationId);
    }
}

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Disburse Loan — <?php echo Helpers::e($app['application_code']); ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="loan-applications.php">Loan Applications</a></li>
                <li class="breadcrumb-item active">Disburse</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-circle-info me-2" style="color:var(--accent-600);"></i>Summary</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Customer</span><span class="v"><?php echo Helpers::e($app['c_first'] . ' ' . ($app['c_middle'] ?? '') . ' ' . $app['c_last']); ?></span></div>
                <div class="kv"><span class="k">Phone</span><span class="v"><?php echo Helpers::e($app['phone_number']); ?></span></div>
                <div class="kv"><span class="k">Product</span><span class="v"><?php echo Helpers::e($app['product_name']); ?></span></div>
                <div class="kv"><span class="k">Approved Amount</span><span class="v"><?php echo Helpers::money($principal); ?></span></div>
                <div class="kv"><span class="k">Rate</span><span class="v"><?php echo rtrim(rtrim(number_format($app['interest_rate'], 2), '0'), '.'); ?>% (<?php echo Helpers::e($method); ?>)</span></div>
                <div class="kv"><span class="k">Term</span><span class="v"><?php echo (int)$app['term_months']; ?> months</span></div>
                <div class="kv"><span class="k">Processing Fee</span><span class="v"><?php echo Helpers::money($procFee); ?></span></div>
                <div class="kv"><span class="k">Insurance Fee</span><span class="v"><?php echo Helpers::money($insFee); ?></span></div>
                <div class="kv"><span class="k fw-semibold">Net Disbursement</span><span class="v fw-bold" style="color:var(--accent-700);"><?php echo Helpers::money($netDisbursed); ?></span></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-hand-holding-dollar me-2" style="color:var(--accent-600);"></i>Confirm Disbursement</h6></div>
            <div class="card-body">
                <form method="post" data-confirm="Disburse this loan? This will create the loan and repayment schedule.">
                    <div class="mb-3">
                        <label class="form-label">Principal (<?php echo Helpers::e(SettingsService::currency()); ?>)</label>
                        <input type="number" class="form-control" name="principal" step="0.01" min="0" value="<?php echo $principal; ?>" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Interest Rate (%)</label>
                            <input type="number" class="form-control" name="rate" step="0.01" min="0" value="<?php echo $app['interest_rate']; ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Term (months)</label>
                            <input type="number" class="form-control" name="term" step="1" min="1" value="<?php echo (int)$app['term_months']; ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Interest Method</label>
                            <select class="form-select" name="interest_method">
                                <option value="declining" <?php echo $method === 'declining' ? 'selected' : ''; ?>>Declining Balance</option>
                                <option value="flat" <?php echo $method === 'flat' ? 'selected' : ''; ?>>Flat</option>
                                <option value="discount" <?php echo $method === 'discount' ? 'selected' : ''; ?>>Discount</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Disbursement Date</label>
                            <input type="date" class="form-control" name="start_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="alert alert-warning mt-3 mb-0 py-2 px-3" style="font-size:.75rem;">
                        <i class="fa-solid fa-circle-info me-1"></i>Fees are deducted from the principal; the net amount is what the customer receives.
                    </div>
                    <button type="submit" class="btn btn-primary w-100 mt-3"><i class="fa-solid fa-hand-holding-dollar me-1"></i>Disburse Now</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card table-card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-table-list me-2" style="color:var(--accent-600);"></i>Repayment Schedule Preview</h6></div>
            <div class="card-body">
                <table class="table table-hover" data-datatable>
                    <thead>
                    <tr><th>#</th><th>Due Date</th><th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Total</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($preview as $r): ?>
                        <tr>
                            <td><?php echo (int)$r['installment_number']; ?></td>
                            <td><?php echo Helpers::dateFmt($r['due_date']); ?></td>
                            <td class="text-end"><?php echo Helpers::money($r['principal_due']); ?></td>
                            <td class="text-end"><?php echo Helpers::money($r['interest_due']); ?></td>
                            <td class="text-end fw-semibold"><?php echo Helpers::money($r['total_due']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>