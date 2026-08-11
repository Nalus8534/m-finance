<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier', 'manager']);

$page_title = 'Due Payments';

$today = date('Y-m-d');
$rows = $conn->query(
    "SELECT rs.*, l.loan_code, l.interest_rate, p.penalty_rate,
            c.first_name AS c_first, c.last_name AS c_last, c.phone_number, c.customer_id
     FROM repayment_schedule rs
     JOIN loans l ON l.loan_id = rs.loan_id
     LEFT JOIN loan_products p ON p.product_id = l.product_id
     JOIN customers c ON c.customer_id = l.customer_id
     WHERE rs.status != 'paid' AND rs.due_date = '$today'
     ORDER BY rs.due_date ASC"
)->fetch_all(MYSQLI_ASSOC);

$upcoming = $conn->query(
    "SELECT rs.*, l.loan_code, c.first_name AS c_first, c.last_name AS c_last, c.phone_number
     FROM repayment_schedule rs
     JOIN loans l ON l.loan_id = rs.loan_id
     JOIN customers c ON c.customer_id = l.customer_id
     WHERE rs.status != 'paid' AND rs.due_date > '$today'
     ORDER BY rs.due_date ASC LIMIT 30"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Due Payments</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Due Payments</li>
            </ol>
        </nav>
    </div>
    <a href="overdue-loans.php" class="btn btn-outline-primary"><i class="fa-solid fa-triangle-exclamation me-1"></i>Overdue Loans</a>
</div>

<div class="card table-card mb-3">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-calendar-check me-2" style="color:var(--accent-600);"></i>Due Today (<?php echo Helpers::dateFmt($today); ?>)</h6></div>
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr>
                <th>Loan</th><th>Customer</th><th>Phone</th>
                <th class="text-end">Due</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): $bal = (float)$r['total_due'] - (float)$r['total_paid']; ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($r['loan_code']); ?></td>
                    <td><?php echo Helpers::e($r['c_first'] . ' ' . $r['c_last']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e($r['phone_number']); ?></td>
                    <td class="text-end"><?php echo Helpers::money($r['total_due']); ?></td>
                    <td class="text-end"><?php echo Helpers::money($r['total_paid']); ?></td>
                    <td class="text-end fw-semibold"><?php echo Helpers::money($bal); ?></td>
                    <td class="text-end">
                        <a href="collections.php?loan_id=<?php echo (int)$r['loan_id']; ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-money-bill-transfer me-1"></i>Collect</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="7" class="table-empty">Nothing due today — nice!</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-calendar-week me-2" style="color:var(--accent-600);"></i>Upcoming Installments</h6></div>
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr>
                <th>Due Date</th><th>Loan</th><th>Customer</th>
                <th class="text-end">Due</th><th class="text-end">Balance</th><th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($upcoming as $r): $bal = (float)$r['total_due'] - (float)$r['total_paid']; ?>
                <tr>
                    <td><?php echo Helpers::dateFmt($r['due_date']); ?></td>
                    <td class="cell-main"><?php echo Helpers::e($r['loan_code']); ?></td>
                    <td><?php echo Helpers::e($r['c_first'] . ' ' . $r['c_last']); ?></td>
                    <td class="text-end"><?php echo Helpers::money($r['total_due']); ?></td>
                    <td class="text-end fw-semibold"><?php echo Helpers::money($bal); ?></td>
                    <td class="text-end">
                        <a href="collections.php?loan_id=<?php echo (int)$r['loan_id']; ?>" class="btn btn-sm btn-light border"><i class="fa-solid fa-money-bill-transfer me-1"></i>Collect</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$upcoming): ?><tr><td colspan="6" class="table-empty">No upcoming installments</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>