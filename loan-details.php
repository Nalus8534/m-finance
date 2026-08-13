<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier', 'manager', 'loan_officer']);

$page_title = 'Loan Details';

$id = (int)($_GET['id'] ?? 0);
$loan = LoanService::getLoan($id);
if (!$loan) {
    flash('error', 'Loan not found.');
    redirect('loans.php');
}

$customer = $conn->query("SELECT * FROM customers WHERE customer_id = " . (int)$loan['customer_id'])->fetch_assoc();
$product  = $conn->query("SELECT * FROM loan_products WHERE product_id = " . (int)$loan['product_id'])->fetch_assoc();
$schedule = LoanService::getSchedule($id);
$collections = CollectionService::getByLoan($id);
$topups = $conn->query("SELECT * FROM loan_topups WHERE loan_id = $id ORDER BY topup_id DESC")->fetch_all(MYSQLI_ASSOC);
$outstanding = LoanService::outstanding($id);
$paidTotal = (float)$loan['total_amount_payable'] - $outstanding;
$paidPct = (float)$loan['total_amount_payable'] > 0 ? $paidTotal / (float)$loan['total_amount_payable'] * 100 : 0;
$nextDue = null;
foreach ($schedule as $r) {
    if ($r['status'] !== 'paid') { $nextDue = $r; break; }
}

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1"><?php echo Helpers::e($loan['loan_code']); ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="loans.php">Loans</a></li>
                <li class="breadcrumb-item active"><?php echo Helpers::e($loan['loan_code']); ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <?php if ($loan['status'] === 'active'): ?>
            <a href="collections.php?loan_id=<?php echo $id; ?>" class="btn btn-primary"><i class="fa-solid fa-money-bill-transfer me-1"></i>Record Payment</a>
            <a href="top-up-loan.php?loan_id=<?php echo $id; ?>" class="btn btn-outline-primary"><i class="fa-solid fa-arrow-trend-up me-1"></i>Top Up</a>
        <?php endif; ?>
        <a href="repayment-schedule.php?loan_id=<?php echo $id; ?>" class="btn btn-outline-primary"><i class="fa-solid fa-table-list me-1"></i>Schedule</a>
        <a href="receipt-lookup.php?code=<?php echo Helpers::e(urlencode($loan['loan_code'])); ?>" class="btn btn-light border"><i class="fa-solid fa-receipt me-1"></i>Receipts</a>
    </div>
</div>

<!-- KPI row -->
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-label">Total Payable</div>
            <div class="stat-value"><?php echo Helpers::money($loan['total_amount_payable']); ?></div>
            <div class="stat-sub">Principal + interest</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-label">Paid to Date</div>
            <div class="stat-value" style="color:var(--green);"><?php echo Helpers::money($paidTotal); ?></div>
            <div class="stat-sub"><?php echo Helpers::percent($paidPct / 100); ?> of total</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-label">Outstanding</div>
            <div class="stat-value" style="color:var(--amber);"><?php echo Helpers::money($outstanding); ?></div>
            <div class="stat-sub">Balance to clear</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-label">Next Installment</div>
            <div class="stat-value" style="font-size:1.1rem;padding-top:2px;"><?php echo $nextDue ? Helpers::money($nextDue['total_due'] - $nextDue['total_paid']) : '—'; ?></div>
            <div class="stat-sub">Due <?php echo $nextDue ? Helpers::dateFmt($nextDue['due_date']) : '—'; ?></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-circle-info me-2" style="color:var(--accent-600);"></i>Loan Overview</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Status</span><span class="v"><?php echo Helpers::badge($loan['status']); ?></span></div>
                <div class="kv"><span class="k">Principal</span><span class="v"><?php echo Helpers::money($loan['principal_amount']); ?></span></div>
                <div class="kv"><span class="k">Rate</span><span class="v"><?php echo rtrim(rtrim(number_format($loan['interest_rate'], 2), '0'), '.'); ?>% (<?php echo Helpers::e($loan['interest_method']); ?>)</span></div>
                <div class="kv"><span class="k">Total Interest</span><span class="v"><?php echo Helpers::money($loan['total_interest']); ?></span></div>
                <div class="kv"><span class="k">Term</span><span class="v"><?php echo (int)$loan['term_months']; ?> months</span></div>
                <div class="kv"><span class="k">Net Disbursed</span><span class="v"><?php echo Helpers::money($loan['disbursed_amount']); ?></span></div>
                <div class="kv"><span class="k">Start</span><span class="v"><?php echo Helpers::dateFmt($loan['start_date']); ?></span></div>
                <div class="kv"><span class="k">End</span><span class="v"><?php echo Helpers::dateFmt($loan['end_date']); ?></span></div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-user me-2" style="color:var(--accent-600);"></i>Customer</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Name</span><span class="v"><?php echo Helpers::e(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')); ?></span></div>
                <div class="kv"><span class="k">Code</span><span class="v"><?php echo Helpers::e($customer['customer_code'] ?? '—'); ?></span></div>
                <div class="kv"><span class="k">Phone</span><span class="v"><?php echo Helpers::e($customer['phone_number'] ?? '—'); ?></span></div>
                <div class="kv"><span class="k">Business</span><span class="v"><?php echo Helpers::e($customer['business_name'] ?? '—'); ?></span></div>
                <a href="customer-details.php?id=<?php echo (int)$loan['customer_id']; ?>" class="btn btn-sm btn-outline-primary mt-2"><i class="fa-solid fa-user me-1"></i>Full Profile</a>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-boxes-stacked me-2" style="color:var(--accent-600);"></i>Product</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Name</span><span class="v"><?php echo Helpers::e($product['product_name'] ?? '—'); ?></span></div>
                <div class="kv"><span class="k">Code</span><span class="v"><?php echo Helpers::e($product['product_code'] ?? '—'); ?></span></div>
                <div class="kv"><span class="k">Penalty Rate</span><span class="v"><?php echo rtrim(rtrim(number_format($product['penalty_rate'] ?? 0, 2), '0'), '.'); ?>% p.a.</span></div>
                <div class="kv"><span class="k">Frequency</span><span class="v"><?php echo Helpers::e(ucfirst($product['repayment_frequency'] ?? 'monthly')); ?></span></div>
                <div class="kv"><span class="k">Proc. Fee</span><span class="v"><?php echo isset($product['processing_fee_type']) && $product['processing_fee_type'] === 'percentage' ? $product['processing_fee_value'] . '%' : Helpers::money($product['processing_fee_value'] ?? 0); ?></span></div>
                <div class="kv"><span class="k">Insurance Fee</span><span class="v"><?php echo isset($product['insurance_fee_type']) && $product['insurance_fee_type'] === 'percentage' ? $product['insurance_fee_value'] . '%' : Helpers::money($product['insurance_fee_value'] ?? 0); ?></span></div>
            </div>
        </div>
    </div>
</div>

<!-- Schedule -->
<div class="card table-card mb-3">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="card-title"><i class="fa-solid fa-table-list me-2" style="color:var(--accent-600);"></i>Repayment Schedule</h6>
        <a href="repayment-schedule.php?loan_id=<?php echo $id; ?>" class="btn btn-sm btn-outline-primary">Full view</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" data-datatable>
                <thead>
                <tr>
                    <th>#</th><th>Due Date</th>
                    <th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Penalty</th><th class="text-end">Total</th>
                    <th class="text-end">Paid</th><th>Status</th><th class="text-end">Balance</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($schedule as $r): $bal = (float)$r['total_due'] - (float)$r['total_paid']; ?>
                    <tr class="<?php echo $bal > 0 && strtotime($r['due_date']) < time() ? 'table-warning' : ''; ?>">
                        <td><?php echo (int)$r['installment_number']; ?></td>
                        <td><?php echo Helpers::dateFmt($r['due_date']); ?> <?php echo $r['days_overdue'] > 0 ? '<span class="badge badge-red">+' . (int)$r['days_overdue'] . 'd</span>' : ''; ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['principal_due']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['interest_due']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['penalty_due']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['total_due']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['total_paid']); ?></td>
                        <td><?php echo Helpers::badge($r['status']); ?></td>
                        <td class="text-end fw-semibold"><?php echo Helpers::money($bal); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$schedule): ?><tr><td colspan="9" class="table-empty">No schedule generated</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Collections -->
<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-money-bill-transfer me-2" style="color:var(--accent-600);"></i>Payment History</h6></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" data-datatable>
                <thead>
                <tr>
                    <th>Payment Code</th><th>Date</th><th>Method</th>
                    <th class="text-end">Amount</th><th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Penalty</th>
                    <th>Received By</th><th class="text-end">Receipt</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($collections as $c): ?>
                    <tr>
                        <td class="cell-main"><?php echo Helpers::e($c['payment_code']); ?></td>
                        <td><?php echo Helpers::dateFmt($c['payment_date']); ?></td>
                        <td><span class="badge badge-gray"><?php echo Helpers::e(str_replace('_', ' ', $c['payment_method'])); ?></span></td>
                        <td class="text-end fw-semibold"><?php echo Helpers::money($c['amount']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($c['principal_amount']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($c['interest_amount']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($c['penalty_amount']); ?></td>
                        <td class="cell-sub"><?php echo 'User#' . (int)$c['received_by']; ?></td>
                        <td class="text-end"><a href="print-receipt.php?id=<?php echo (int)$c['collection_id']; ?>" class="btn btn-sm btn-light border" target="_blank"><i class="fa-solid fa-receipt"></i></a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$collections): ?><tr><td colspan="9" class="table-empty">No payments recorded yet</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($topups): ?>
<!-- Top-up history -->
<div class="card table-card mt-3">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-arrow-trend-up me-2" style="color:var(--accent-600);"></i>Top-Up History</h6></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" data-datatable>
                <thead>
                <tr>
                    <th>Date</th>
                    <th class="text-end">Top-Up</th>
                    <th class="text-end">Prev. Balance</th>
                    <th class="text-end">New Principal</th>
                    <th class="text-end">Proc. Fee</th>
                    <th class="text-end">Insurance</th>
                    <th class="text-end">Net Payout</th>
                    <th>Term / End</th>
                    <th>By</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($topups as $t): ?>
                    <tr>
                        <td class="cell-sub"><?php echo Helpers::dateFmt($t['created_at']); ?></td>
                        <td class="text-end fw-semibold"><?php echo Helpers::money($t['topup_amount']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($t['previous_balance']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($t['new_principal']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($t['processing_fee']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($t['insurance_fee']); ?></td>
                        <td class="text-end" style="color:var(--accent-700);"><?php echo Helpers::money($t['net_disbursed']); ?></td>
                        <td class="cell-sub"><?php echo (int)$t['new_term_months']; ?> mo / <?php echo Helpers::dateFmt($t['new_end_date']); ?></td>
                        <td class="cell-sub">User#<?php echo (int)$t['created_by']; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>