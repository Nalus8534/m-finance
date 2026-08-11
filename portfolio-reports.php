<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager']);

$page_title = 'Loan Portfolio Report';

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$f = $conn->real_escape_string($from);
$t = $conn->real_escape_string($to);

$totalLoans = (int)$conn->query("SELECT COUNT(*) FROM loans")->fetch_row()[0];
$disbursed = (float)$conn->query("SELECT COALESCE(SUM(disbursed_amount),0) FROM loans WHERE status IN ('active','completed','defaulted','written_off')")->fetch_row()[0];
$outstanding = (float)$conn->query("SELECT COALESCE(SUM(principal_due - principal_paid),0) FROM repayment_schedule")->fetch_row()[0];
$disbursedInRange = (float)$conn->query("SELECT COALESCE(SUM(disbursed_amount),0) FROM loans WHERE created_at BETWEEN '$f 00:00:00' AND '$t 23:59:59'")->fetch_row()[0];
$completed = (int)$conn->query("SELECT COUNT(*) FROM loans WHERE status = 'completed'")->fetch_row()[0];

/* by product */
$byProduct = $conn->query(
    "SELECT p.product_code, p.product_name, COUNT(l.loan_id) AS cnt,
            COALESCE(SUM(l.disbursed_amount),0) AS disbursed,
            COALESCE(SUM(CASE WHEN l.status IN ('active','defaulted') THEN (SELECT COALESCE(SUM(rs2.principal_due - rs2.principal_paid),0) FROM repayment_schedule rs2 WHERE rs2.loan_id = l.loan_id) ELSE 0 END),0) AS outstanding
     FROM loan_products p
     LEFT JOIN loans l ON l.product_id = p.product_id
     GROUP BY p.product_id ORDER BY cnt DESC"
)->fetch_all(MYSQLI_ASSOC);

/* by status */
$byStatus = $conn->query(
    "SELECT status, COUNT(*) AS cnt, COALESCE(SUM(disbursed_amount),0) AS disbursed
     FROM loans GROUP BY status ORDER BY disbursed DESC"
)->fetch_all(MYSQLI_ASSOC);

/* top disbursement month trend: last 6 months */
$trend = [];
for ($i = 5; $i >= 0; $i--) {
    $ms = date('Y-m-01', strtotime("-$i months"));
    $me = date('Y-m-t', strtotime("-$i months"));
    $amt = (float)$conn->query("SELECT COALESCE(SUM(disbursed_amount),0) FROM loans WHERE created_at BETWEEN '$ms' AND '$me 23:59:59'")->fetch_row()[0];
    $trend[] = ['m' => date('M y', strtotime($ms)), 'amt' => $amt];
}
$trendVals = array_column($trend, 'amt');
$maxTrend = $trendVals ? max(1, ...$trendVals) : 1;

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Loan Portfolio Report</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="reports.php">Report Center</a></li>
                <li class="breadcrumb-item active">Loan Portfolio</li>
            </ol>
        </nav>
    </div>
    <form method="get" action="portfolio-reports.php" class="d-flex gap-2 align-items-center">
        <input type="date" class="form-control form-control-sm" name="from" value="<?php echo $from; ?>" style="width:auto;">
        <span class="text-muted small">to</span>
        <input type="date" class="form-control form-control-sm" name="to" value="<?php echo $to; ?>" style="width:auto;">
        <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-play me-1"></i>Run</button>
        <a href="reports.php" class="btn btn-sm btn-light border"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
    </form>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon accent"><i class="fa-solid fa-layer-group"></i></div><div><span class="stat-label">Total Loans</span><span class="stat-value"><?php echo number_format($totalLoans); ?></span><small class="stat-sub"><?php echo $completed; ?> completed</small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-hand-holding-dollar"></i></div><div><span class="stat-label">Disbursed (All Time)</span><span class="stat-value"><?php echo Helpers::money($disbursed); ?></span><small class="stat-sub"><?php echo Helpers::money($disbursedInRange); ?> in period</small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon blue"><i class="fa-solid fa-piggy-bank"></i></div><div><span class="stat-label">Outstanding Principal</span><span class="stat-value"><?php echo Helpers::money($outstanding); ?></span><small class="stat-sub">remaining on active loans</small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon amber"><i class="fa-solid fa-arrow-trend-up"></i></div><div><span class="stat-label">Avg Loan Size</span><span class="stat-value"><?php echo $totalLoans ? Helpers::money($disbursed / $totalLoans) : Helpers::money(0); ?></span><small class="stat-sub">disbursed / total loans</small></div></div></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card table-card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-boxes-stacked me-2" style="color:var(--accent-600);"></i>Portfolio by Product</h6></div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Product</th><th class="text-end">Loans</th><th class="text-end">Disbursed</th><th class="text-end">Outstanding</th></tr></thead>
                    <tbody>
                    <?php foreach ($byProduct as $r): ?>
                        <tr>
                            <td><span class="cell-main"><?php echo Helpers::e($r['product_name']); ?></span><span class="cell-sub d-block"><?php echo Helpers::e($r['product_code']); ?></span></td>
                            <td class="text-end"><?php echo (int)$r['cnt']; ?></td>
                            <td class="text-end"><?php echo Helpers::money($r['disbursed']); ?></td>
                            <td class="text-end fw-semibold"><?php echo Helpers::money($r['outstanding']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="table-light fw-bold"><td>Total</td><td class="text-end"><?php echo $totalLoans; ?></td><td class="text-end"><?php echo Helpers::money($disbursed); ?></td><td class="text-end"><?php echo Helpers::money($outstanding); ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card table-card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-chart-pie me-2" style="color:var(--accent-600);"></i>Status Distribution</h6></div>
            <div class="card-body">
                <?php $totalDispStatus = array_sum(array_column($byStatus, 'disbursed')) ?: 1; ?>
                <table class="table table-sm mb-3">
                    <thead><tr><th>Status</th><th class="text-end">Loans</th><th class="text-end">Disbursed</th><th class="text-end">Share</th></tr></thead>
                    <tbody>
                    <?php foreach ($byStatus as $r): ?>
                        <tr>
                            <td><span class="badge badge-<?php echo match ($r['status']) { 'active' => 'green', 'completed' => 'blue', 'defaulted' => 'red', 'written_off' => 'grey', 'pending' => 'amber', 'approved' => 'green', default => 'grey' }; ?>"><?php echo Helpers::e(ucfirst($r['status'])); ?></span></td>
                            <td class="text-end"><?php echo (int)$r['cnt']; ?></td>
                            <td class="text-end"><?php echo Helpers::money($r['disbursed']); ?></td>
                            <td class="text-end cell-sub"><?php echo number_format((float)$r['disbursed'] / $totalDispStatus * 100, 1); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <h6 class="text-muted small fw-semibold mb-2">Disbursement Trend <span class="text-muted fw-normal">(6 months)</span></h6>
                <div class="d-flex align-items-end gap-2" style="height:90px;">
                    <?php foreach ($trend as $t): ?>
                    <div class="flex-grow-1 d-flex flex-column justify-content-end text-center">
                        <div class="bar-value small text-muted"><?php echo Helpers::moneyShort($t['amt']); ?></div>
                        <div class="rounded-top" style="height:<?php echo max(4, round($t['amt'] / $maxTrend * 64)); ?>px;background:linear-gradient(180deg,#14B8A6,#0F766E);"></div>
                        <div class="small text-muted mt-1"><?php echo $t['m']; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>