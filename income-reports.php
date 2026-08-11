<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager']);

$page_title = 'Income Report';

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$f = $conn->real_escape_string($from);
$t = $conn->real_escape_string($to);

$total = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM income WHERE income_date BETWEEN '$f' AND '$t' AND status IN ('verified','reconciled')")->fetch_row()[0];

$byCategory = $conn->query(
    "SELECT ic.category_code, ic.category_name, COALESCE(SUM(i.amount),0) AS total, COUNT(i.income_id) AS cnt
     FROM income_categories ic
     LEFT JOIN income i ON i.category_id = ic.category_id AND i.income_date BETWEEN '$f' AND '$t' AND i.status IN ('verified','reconciled')
     GROUP BY ic.category_id ORDER BY total DESC"
)->fetch_all(MYSQLI_ASSOC);

$byMethod = $conn->query(
    "SELECT payment_method, COALESCE(SUM(amount),0) AS total
     FROM income WHERE income_date BETWEEN '$f' AND '$t' AND status IN ('verified','reconciled')
     GROUP BY payment_method ORDER BY total DESC"
)->fetch_all(MYSQLI_ASSOC);

$entries = $conn->query(
    "SELECT i.*, ic.category_name, c.first_name, c.last_name
     FROM income i
     JOIN income_categories ic ON ic.category_id = i.category_id
     LEFT JOIN customers c ON c.customer_id = i.customer_id
     WHERE i.income_date BETWEEN '$f' AND '$t' AND i.status IN ('verified','reconciled')
     ORDER BY i.income_date DESC, i.income_id DESC"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Income Report</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="reports.php">Report Center</a></li>
                <li class="breadcrumb-item active">Income Report</li>
            </ol>
        </nav>
    </div>
    <form method="get" action="income-reports.php" class="d-flex gap-2 align-items-center">
        <input type="date" class="form-control form-control-sm" name="from" value="<?php echo $from; ?>" style="width:auto;">
        <span class="text-muted small">to</span>
        <input type="date" class="form-control form-control-sm" name="to" value="<?php echo $to; ?>" style="width:auto;">
        <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-play me-1"></i>Run</button>
        <a href="income.php" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-plus me-1"></i>Manage Income</a>
    </form>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-sack-dollar"></i></div><div><span class="stat-label">Total Income</span><span class="stat-value"><?php echo Helpers::money($total); ?></span><small class="stat-sub"><?php echo Helpers::dateFmt($from); ?> → <?php echo Helpers::dateFmt($to); ?></small></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon accent"><i class="fa-solid fa-list-check"></i></div><div><span class="stat-label">Transactions</span><span class="stat-value"><?php echo number_format(array_sum(array_column($byCategory, 'cnt'))); ?></span><small class="stat-sub">verified entries in period</small></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon blue"><i class="fa-solid fa-wallet"></i></div><div><span class="stat-label">Top Method</span><span class="stat-value" style="font-size:1.05rem;"><?php echo Helpers::e(ucfirst(str_replace('_', ' ', $byMethod[0]['payment_method'] ?? '—'))); ?></span><small class="stat-sub"><?php echo Helpers::money($byMethod[0]['total'] ?? 0); ?></small></div></div></div>
</div>

<div class="card table-card mb-3">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-tags me-2" style="color:var(--accent-600);"></i>Income by Category</h6></div>
    <div class="card-body">
        <table class="table table-sm mb-0">
            <thead><tr><th>Category</th><th class="text-end">Entries</th><th class="text-end">Amount</th><th class="text-end" style="width:140px;">Share</th></tr></thead>
            <tbody>
            <?php foreach ($byCategory as $r): $share = $total > 0 ? (float)$r['total'] / $total * 100 : 0; ?>
                <tr>
                    <td><span class="cell-main"><?php echo Helpers::e($r['category_name']); ?></span><span class="cell-sub d-block"><?php echo Helpers::e($r['category_code']); ?></span></td>
                    <td class="text-end"><?php echo (int)$r['cnt']; ?></td>
                    <td class="text-end fw-semibold"><?php echo Helpers::money($r['total']); ?></td>
                    <td class="text-end">
                        <div class="d-flex align-items-center gap-2 justify-content-end">
                            <div class="progress flex-grow-1" style="height:6px;background:#EFF3F8;"><div class="progress-bar" style="width:<?php echo $share; ?>%;background:#10B981;"></div></div>
                            <span class="cell-sub"><?php echo number_format($share, 1); ?>%</span>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <tr class="table-light fw-bold"><td>Total</td><td class="text-end"><?php echo number_format(array_sum(array_column($byCategory, 'cnt'))); ?></td><td class="text-end"><?php echo Helpers::money($total); ?></td><td class="text-end">100%</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-list me-2" style="color:var(--accent-600);"></i>Entries in Period</h6></div>
    <div class="card-body">
        <table class="table table-hover mb-0" data-datatable>
            <thead><tr><th>Code</th><th>Date</th><th>Category</th><th>Description</th><th>From</th><th>Method</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($entries as $r): ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($r['income_code']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($r['income_date']); ?></td>
                    <td><?php echo Helpers::e($r['category_name']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(mb_strimwidth($r['description'] ?? '', 0, 60, 'Ã¦')); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e($r['received_from'] ?: trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: '—'); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(ucfirst(str_replace('_', ' ', $r['payment_method']))); ?></td>
                    <td class="text-end fw-semibold text-success"><?php echo Helpers::money($r['amount']); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$entries): ?><tr><td colspan="7" class="table-empty">No income entries in this period</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>