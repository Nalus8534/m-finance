<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager']);

$page_title = 'Expense Report';

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$f = $conn->real_escape_string($from);
$t = $conn->real_escape_string($to);

$total = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN '$f' AND '$t' AND status IN ('approved','paid')")->fetch_row()[0];
$pending = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN '$f' AND '$t' AND status = 'pending'")->fetch_row()[0];

$byCategory = $conn->query(
    "SELECT ec.category_code, ec.category_name, ec.budget_amount, COALESCE(SUM(e.amount),0) AS total, COUNT(e.expense_id) AS cnt
     FROM expense_categories ec
     LEFT JOIN expenses e ON e.category_id = ec.category_id AND e.expense_date BETWEEN '$f' AND '$t' AND e.status IN ('approved','paid')
     GROUP BY ec.category_id ORDER BY total DESC"
)->fetch_all(MYSQLI_ASSOC);

$totalBudget = array_sum(array_column($byCategory, 'budget_amount'));

$byMethod = $conn->query(
    "SELECT payment_method, COALESCE(SUM(amount),0) AS total
     FROM expenses WHERE expense_date BETWEEN '$f' AND '$t' AND status IN ('approved','paid')
     GROUP BY payment_method ORDER BY total DESC"
)->fetch_all(MYSQLI_ASSOC);

$entries = $conn->query(
    "SELECT e.*, ec.category_name FROM expenses e
     JOIN expense_categories ec ON ec.category_id = e.category_id
     WHERE e.expense_date BETWEEN '$f' AND '$t' AND e.status IN ('approved','paid')
     ORDER BY e.expense_date DESC, e.expense_id DESC"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Expense Report</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="reports.php">Report Center</a></li>
                <li class="breadcrumb-item active">Expense Report</li>
            </ol>
        </nav>
    </div>
    <form method="get" action="expense-reports.php" class="d-flex gap-2 align-items-center">
        <input type="date" class="form-control form-control-sm" name="from" value="<?php echo $from; ?>" style="width:auto;">
        <span class="text-muted small">to</span>
        <input type="date" class="form-control form-control-sm" name="to" value="<?php echo $to; ?>" style="width:auto;">
        <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-play me-1"></i>Run</button>
        <a href="expenses.php" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-plus me-1"></i>Manage Expenses</a>
    </form>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon red"><i class="fa-solid fa-sack-xmark"></i></div><div><span class="stat-label">Total Expenses</span><span class="stat-value"><?php echo Helpers::money($total); ?></span><small class="stat-sub"><?php echo Helpers::dateFmt($from); ?> → <?php echo Helpers::dateFmt($to); ?></small></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon amber"><i class="fa-solid fa-hourglass-half"></i></div><div><span class="stat-label">Pending Approval</span><span class="stat-value"><?php echo Helpers::money($pending); ?></span><small class="stat-sub">not yet approved in period</small></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon accent"><i class="fa-solid fa-bullseye"></i></div><div><span class="stat-label">vs Budget</span><span class="stat-value"><?php echo $totalBudget > 0 ? number_format($total / $totalBudget * 100, 1) . '%' : '—'; ?></span><small class="stat-sub">category budgets total <?php echo Helpers::money($totalBudget); ?></small></div></div></div>
</div>

<div class="card table-card mb-3">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-tags me-2" style="color:var(--accent-600);"></i>Expenses by Category</h6></div>
    <div class="card-body">
        <table class="table table-sm mb-0">
            <thead><tr><th>Category</th><th class="text-end">Entries</th><th class="text-end">Amount</th><th class="text-end">Budget</th><th class="text-end" style="width:140px;">Budget Used</th></tr></thead>
            <tbody>
            <?php foreach ($byCategory as $r): $budget = (float)$r['budget_amount']; $used = $budget > 0 ? (float)$r['total'] / $budget * 100 : 0; ?>
                <tr>
                    <td><span class="cell-main"><?php echo Helpers::e($r['category_name']); ?></span><span class="cell-sub d-block"><?php echo Helpers::e($r['category_code']); ?></span></td>
                    <td class="text-end"><?php echo (int)$r['cnt']; ?></td>
                    <td class="text-end fw-semibold"><?php echo Helpers::money($r['total']); ?></td>
                    <td class="text-end cell-sub"><?php echo Helpers::money($budget); ?></td>
                    <td class="text-end">
                        <?php if ($budget > 0): ?>
                        <div class="d-flex align-items-center gap-2 justify-content-end">
                            <div class="progress flex-grow-1" style="height:6px;background:#EFF3F8;">
                                <div class="progress-bar" style="width:<?php echo min(100, $used); ?>%;background:<?php echo $used > 100 ? '#EF4444' : ($used > 80 ? '#F59E0B' : '#0D9488'); ?>;"></div>
                            </div>
                            <span class="cell-sub <?php echo $used > 100 ? 'text-danger fw-semibold' : ''; ?>"><?php echo number_format($used, 0); ?>%</span>
                        </div>
                        <?php else: ?><span class="text-muted small">no budget</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <tr class="table-light fw-bold"><td>Total</td><td class="text-end"><?php echo number_format(array_sum(array_column($byCategory, 'cnt'))); ?></td><td class="text-end"><?php echo Helpers::money($total); ?></td><td class="text-end"><?php echo Helpers::money($totalBudget); ?></td><td class="text-end"><?php echo $totalBudget > 0 ? number_format($total / $totalBudget * 100, 1) . '%' : '—'; ?></td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-list me-2" style="color:var(--accent-600);"></i>Entries in Period</h6></div>
    <div class="card-body">
        <table class="table table-hover mb-0" data-datatable>
            <thead><tr><th>Code</th><th>Date</th><th>Category</th><th>Description</th><th>Paid To</th><th>Method</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($entries as $r): ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($r['expense_code']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($r['expense_date']); ?></td>
                    <td><?php echo Helpers::e($r['category_name']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(mb_strimwidth($r['description'] ?? '', 0, 60, 'Ã¦')); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e($r['paid_to'] ?? '—'); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(ucfirst(str_replace('_', ' ', $r['payment_method']))); ?></td>
                    <td class="text-end fw-semibold text-danger"><?php echo Helpers::money($r['amount']); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$entries): ?><tr><td colspan="7" class="table-empty">No expense entries in this period</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>