<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier', 'manager', 'loan_officer']);

$page_title = 'Repayment Schedule';

$loanId = (int)($_GET['loan_id'] ?? 0);
$loan = LoanService::getLoan($loanId);
if (!$loan) {
    flash('error', 'Loan not found.');
    redirect('loans.php');
}

$customer = $conn->query("SELECT first_name, last_name, phone_number FROM customers WHERE customer_id = " . (int)$loan['customer_id'])->fetch_assoc();
$schedule = LoanService::getSchedule($loanId);
$outstanding = LoanService::outstanding($loanId);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Repayment Schedule — <?php echo Helpers::e($loan['loan_code']); ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="loan-details.php?id=<?php echo $loanId; ?>">Loan Details</a></li>
                <li class="breadcrumb-item active">Schedule</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-label">Customer</div>
            <div class="stat-value" style="font-size:1.05rem;"><?php echo Helpers::e(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')); ?></div>
            <div class="stat-sub"><?php echo Helpers::e($customer['phone_number'] ?? ''); ?></div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-label">Total Payable</div>
            <div class="stat-value"><?php echo Helpers::money($loan['total_amount_payable']); ?></div>
            <div class="stat-sub"><?php echo Helpers::dateFmt($loan['end_date']); ?> end date</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-label">Outstanding</div>
            <div class="stat-value" style="color:var(--amber);"><?php echo Helpers::money($outstanding); ?></div>
            <div class="stat-sub"><?php echo Helpers::e(ucfirst($loan['status'])); ?> loan</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="stat-label">Status</div>
            <div class="stat-value" style="font-size:1.1rem;padding-top:6px;"><?php echo Helpers::badge($loan['status']); ?></div>
            <div class="stat-sub"><?php echo (int)$loan['term_months']; ?> months · <?php echo rtrim(rtrim(number_format($loan['interest_rate'], 2), '0'), '.'); ?>% <?php echo Helpers::e($loan['interest_method']); ?></div>
        </div>
    </div>
</div>

<div class="card table-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" data-datatable>
                <thead>
                <tr>
                    <th>#</th><th>Due Date</th><th>Status</th>
                    <th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Penalty</th><th class="text-end">Total</th>
                    <th class="text-end">Paid</th><th class="text-end">Balance</th><th>Paid On</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($schedule as $r): $bal = (float)$r['total_due'] - (float)$r['total_paid']; ?>
                    <tr>
                        <td><?php echo (int)$r['installment_number']; ?></td>
                        <td><?php echo Helpers::dateFmt($r['due_date']); ?></td>
                        <td><?php echo Helpers::badge($r['status']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['principal_due']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['interest_due']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['penalty_due']); ?></td>
                        <td class="text-end fw-semibold"><?php echo Helpers::money($r['total_due']); ?></td>
                        <td class="text-end"><?php echo Helpers::money($r['total_paid']); ?></td>
                        <td class="text-end <?php echo $bal > 0 ? 'text-danger fw-semibold' : ''; ?>"><?php echo Helpers::money($bal); ?></td>
                        <td class="cell-sub"><?php echo Helpers::dateFmt($r['payment_date']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>