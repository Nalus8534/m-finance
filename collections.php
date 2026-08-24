<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier', 'manager']);

$page_title = 'Record Collection';

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'record') {
    $result = CollectionService::record([
        'loan_id'         => (int)$_POST['loan_id'],
        'amount'          => (float)$_POST['amount'],
        'payment_date'    => $_POST['payment_date'] ?: date('Y-m-d'),
        'payment_method'  => $_POST['payment_method'] ?? 'cash',
        'reference_number' => $_POST['reference_number'] ?? '',
        'manual_penalty'  => $_POST['manual_penalty'] ?? null,
        'received_by'     => currentUserId(),
    ]);
    if ($result['ok']) {
        flash('success', 'Payment ' . $result['payment_code'] . ' recorded successfully.');
        redirect('collections.php?receipt=' . $result['collection_id']);
    } else {
        flash('error', $result['error'] ?? 'Payment could not be recorded.');
        redirect('collections.php');
    }
}

$receiptId = (int)($_GET['receipt'] ?? 0);
$prefillLoan = (int)($_GET['loan_id'] ?? 0);

// active loans for the picker
$loans = $conn->query(
    "SELECT l.loan_id, l.loan_code, l.status, c.first_name AS c_first, c.last_name AS c_last
     FROM loans l JOIN customers c ON c.customer_id = l.customer_id
     WHERE l.status = 'active'
     ORDER BY l.loan_id DESC"
)->fetch_all(MYSQLI_ASSOC);

$recent = CollectionService::recent(25);
$statToday = CollectionService::todayTotal();
$statMonth = CollectionService::monthTotal();

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Record Collection</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Record Collection</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <span class="stat-card py-2 px-3" style="border-radius:1px;"><span class="stat-label d-block">Today</span><span class="stat-value" style="font-size:1.3rem;margin:2px 0 0;"><?php echo Helpers::money($statToday); ?></span></span>
        <span class="stat-card py-2 px-3" style="border-radius:1px;"><span class="stat-label d-block">This Month</span><span class="stat-value" style="font-size:1.3rem;margin:2px 0 0;"><?php echo Helpers::money($statMonth); ?></span></span>
    </div>
</div>

<?php if ($receiptId): ?>
    <div class="alert alert-success alert-dismissible fade show mb-3">
        <i class="fa-solid fa-circle-check me-2"></i><strong>Payment recorded.</strong> View or print the receipt below.
        <div class="mt-2">
            <a href="print-receipt.php?id=<?php echo $receiptId; ?>" target="_blank" class="btn btn-sm btn-primary"><i class="fa-solid fa-print me-1"></i>Print Receipt</a>
            <a href="loan-details.php?id=<?php echo (int)($result['loan_id'] ?? 0); ?>" class="btn btn-sm btn-light border">Loan Details</a>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-money-bill-transfer me-2" style="color:var(--accent-600);"></i>Payment Form</h6></div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="record">
                    <div class="mb-3">
                        <label class="form-label">Active Loan <span class="required-star">*</span></label>
                        <select class="form-select" name="loan_id" id="loanSelect" required onchange="loadLoanInfo()">
                            <option value="">— Select loan —</option>
                            <?php foreach ($loans as $l): ?>
                                <option value="<?php echo (int)$l['loan_id']; ?>" <?php echo $prefillLoan === (int)$l['loan_id'] ? 'selected' : ''; ?>>
                                    <?php echo Helpers::e($l['loan_code'] . ' — ' . $l['c_first'] . ' ' . $l['c_last']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="loanInfo" class="mb-3"></div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Amount (<?php echo Helpers::e(SettingsService::currency()); ?>) <span class="required-star">*</span></label>
                            <input type="number" class="form-control" name="amount" id="payAmount" step="0.01" min="0.01" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment Date <span class="required-star">*</span></label>
                            <input type="date" class="form-control" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Method</label>
                            <select class="form-select" name="payment_method">
                                <option value="cash">Cash</option>
                                <option value="mobile_money">Mobile Money</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Reference No.</label>
                            <input type="text" class="form-control" name="reference_number" placeholder="Trx ID / cheque no.">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Manual Penalty Override (optional)</label>
                            <input type="number" class="form-control" name="manual_penalty" step="0.01" min="0" placeholder="Leave blank to auto-calculate">
                        </div>
                    </div>

                    <div class="alert alert-info mt-3 mb-0 py-2 px-3" style="font-size:.75rem;">
                        <i class="fa-solid fa-circle-info me-1"></i>Allocation order: <strong>penalty → interest → principal</strong>. Interest and penalty are booked as verified income automatically.
                    </div>
                    <button type="submit" class="btn btn-primary w-100 mt-3" data-confirm="Record this collection?">
                        <i class="fa-solid fa-check me-1"></i>Record Payment
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card table-card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-clock-rotate-left me-2" style="color:var(--accent-600);"></i>Recent Collections</h6></div>
            <div class="card-body">
                <table class="table table-hover" data-datatable>
                    <thead>
                    <tr>
                        <th>Code</th><th>Loan</th><th>Customer</th><th>Date</th>
                        <th class="text-end">Amount</th><th class="text-end">Prin/Int/Pen</th><th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recent as $c): ?>
                        <tr>
                            <td class="cell-main"><?php echo Helpers::e($c['payment_code']); ?></td>
                            <td class="cell-sub"><?php echo Helpers::e($c['loan_code']); ?></td>
                            <td><?php echo Helpers::e($c['first_name'] . ' ' . $c['last_name']); ?></td>
                            <td class="cell-sub"><?php echo Helpers::dateFmt($c['payment_date']); ?></td>
                            <td class="text-end fw-semibold"><?php echo Helpers::money($c['amount']); ?></td>
                            <td class="cell-sub text-end"><?php echo Helpers::money($c['principal_amount']); ?> / <?php echo Helpers::money($c['interest_amount']); ?> / <?php echo Helpers::money($c['penalty_amount']); ?></td>
                            <td class="text-end">
                                <a href="print-receipt.php?id=<?php echo (int)$c['collection_id']; ?>" target="_blank" class="btn btn-sm btn-light border" title="Receipt"><i class="fa-solid fa-receipt"></i></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$recent): ?><tr><td colspan="7" class="table-empty">No collections yet</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function loadLoanInfo() {
    var loanId = document.getElementById('loanSelect').value;
    var box = document.getElementById('loanInfo');
    if (!loanId) { box.innerHTML = ''; return; }
    fetch('ajax/loan-info.php?loan_id=' + loanId)
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (!d.ok) { box.innerHTML = '<div class="alert alert-danger py-2 px-3" style="font-size:.8rem;">' + d.error + '</div>'; return; }
            var l = d.loan;
            var html = '<div class="p-3" style="background:var(--surface-2);border:1px solid var(--border);border-radius:1px;">';
            html += '<div class="d-flex justify-content-between mb-1"><span class="text-muted" style="font-size:.72rem;">Customer</span><strong style="font-size:.78rem;">' + l.customer + ' (' + (l.phone || '—') + ')</strong></div>';
            html += '<div class="d-flex justify-content-between mb-1"><span class="text-muted" style="font-size:.72rem;">Outstanding</span><strong style="font-size:.78rem;">' + l.outstanding.toLocaleString('en-US', {minimumFractionDigits: 2}) + '</strong></div>';
            if (d.next_due) {
                html += '<div class="d-flex justify-content-between mb-1"><span class="text-muted" style="font-size:.72rem;">Next due</span><strong style="font-size:.78rem;">' + d.next_due.amount.toLocaleString('en-US', {minimumFractionDigits: 2}) + ' on ' + d.next_due.date + (d.next_due.overdue > 0 ? ' <span class="badge badge-red">+' + d.next_due.overdue + 'd</span>' : '') + '</strong></div>';
            }
            html += '<div class="d-flex justify-content-between"><span class="text-muted" style="font-size:.72rem;">Status</span>' + (l.is_defaulted ? '<span class="badge badge-red">Defaulted</span>' : '<span class="badge badge-teal">Active</span>') + '</div>';
            html += '</div>';
            box.innerHTML = html;
        });
}
$(function () { loadLoanInfo(); });
</script>

<?php include 'includes/footer.php'; ?>