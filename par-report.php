<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager', 'loan_officer']);

$page_title = 'PAR Report';

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$f = $conn->real_escape_string($from);
$t = $conn->real_escape_string($to);

$loans = $conn->query(
    "SELECT l.loan_id, l.loan_code, l.principal_amount, l.disbursed_amount,
            c.first_name, c.last_name, c.phone_number, l.status,
            (SELECT COALESCE(SUM(rs2.principal_due - rs2.principal_paid),0) FROM repayment_schedule rs2 WHERE rs2.loan_id = l.loan_id AND rs2.status != 'paid') AS outstanding,
            (SELECT MAX(rs3.days_overdue) FROM repayment_schedule rs3 WHERE rs3.loan_id = l.loan_id AND rs3.status != 'paid') AS days_overdue
     FROM loans l
     JOIN customers c ON c.customer_id = l.customer_id
     WHERE l.status IN ('active','defaulted')
     ORDER BY outstanding DESC"
)->fetch_all(MYSQLI_ASSOC);

$buckets = [
    'current' => ['label' => 'Current (0 days)', 'min' => -1, 'max' => 0, 'loans' => [], 'amount' => 0],
    'b30'     => ['label' => '1 “ 30 days', 'min' => 1, 'max' => 30, 'loans' => [], 'amount' => 0],
    'b60'     => ['label' => '31 “ 60 days', 'min' => 31, 'max' => 60, 'loans' => [], 'amount' => 0],
    'b90'     => ['label' => '61 “ 90 days', 'min' => 61, 'max' => 90, 'loans' => [], 'amount' => 0],
    'b90plus' => ['label' => '90+ days', 'min' => 91, 'max' => PHP_INT_MAX, 'loans' => [], 'amount' => 0],
];

foreach ($loans as $l) {
    $days = (int)$l['days_overdue'];
    foreach ($buckets as $key => &$b) {
        if ($days >= $b['min'] && $days <= $b['max']) {
            $b['loans'][] = $l;
            $b['amount'] += (float)$l['outstanding'];
            break;
        }
    }
    unset($b);
}

$totalOut = array_sum(array_column($buckets, 'amount'));
$atRisk = $totalOut - $buckets['current']['amount'];
$parRatio = $totalOut > 0 ? $atRisk / $totalOut * 100 : 0;
$activeCount = count($loans);

/* npl loans (90+ or defaulted) */
$nplLoans = array_merge($buckets['b90plus']['loans'], array_values(array_filter($loans, fn($l) => $l['status'] === 'defaulted' && (int)$l['days_overdue'] < 91)));
$seen = [];
$nplLoans = array_values(array_filter($nplLoans, function ($l) use (&$seen) {
    if (in_array((int)$l['loan_id'], $seen, true)) return false;
    $seen[] = (int)$l['loan_id'];
    return true;
}));
$nplAmount = array_sum(array_map(fn($l) => (float)$l['outstanding'], $nplLoans));

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Portfolio at Risk (PAR)</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="reports.php">Report Center</a></li>
                <li class="breadcrumb-item active">PAR Report</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <span class="text-muted small"><i class="fa-solid fa-calendar me-1"></i>As of <?php echo date('d M Y'); ?></span>
        <a href="reports.php" class="btn btn-sm btn-light border"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon accent"><i class="fa-solid fa-coins"></i></div><div><span class="stat-label">Total Outstanding</span><span class="stat-value"><?php echo Helpers::money($totalOut); ?></span><small class="stat-sub"><?php echo $activeCount; ?> active loans</small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-shield-halved"></i></div><div><span class="stat-label">Performing (Current)</span><span class="stat-value"><?php echo Helpers::money($buckets['current']['amount']); ?></span><small class="stat-sub"><?php echo count($buckets['current']['loans']); ?> loans on schedule</small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon red"><i class="fa-solid fa-triangle-exclamation"></i></div><div><span class="stat-label">At Risk (PAR)</span><span class="stat-value"><?php echo Helpers::money($atRisk); ?></span><small class="stat-sub"><?php echo number_format($parRatio, 2); ?>% of portfolio</small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon amber"><i class="fa-solid fa-file-invoice-dollar"></i></div><div><span class="stat-label">NPL ≥ 90 days</span><span class="stat-value"><?php echo Helpers::money($nplAmount); ?></span><small class="stat-sub"><?php echo count($nplLoans); ?> loans (incl. defaulted)</small></div></div></div>
</div>

<div class="card table-card mb-3">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-percent me-2" style="color:var(--accent-600);"></i>PAR by Aging Bucket</h6></div>
    <div class="card-body">
        <table class="table table-sm mb-0">
            <thead><tr><th>Bucket</th><th class="text-end">Loans</th><th class="text-end">Outstanding</th><th class="text-end" style="width:140px;">% of Portfolio</th><th class="text-end" style="width:220px;">Bucket PAR</th></tr></thead>
            <tbody>
            <?php foreach ($buckets as $b):
                $share = $totalOut > 0 ? $b['amount'] / $totalOut * 100 : 0;
                $bucketPar = $totalOut > 0 ? $b['amount'] / $totalOut * 100 : 0;
                ?>
                <tr>
                    <td class="fw-semibold"><?php echo $b['label']; ?></td>
                    <td class="text-end"><?php echo count($b['loans']); ?></td>
                    <td class="text-end"><?php echo Helpers::money($b['amount']); ?></td>
                    <td class="text-end">
                        <div class="d-flex align-items-center gap-2 justify-content-end">
                            <div class="progress flex-grow-1" style="height:6px;background:#EFF3F8;">
                                <div class="progress-bar" style="width:<?php echo $share; ?>%;background:<?php echo ($b['max'] >= 61 || $b['min'] >= 61) ? '#EF4444' : (($b['max'] >= 31 || $b['min'] >= 31) ? '#F59E0B' : ($b['max'] >= 1 ? '#0F766E' : '#10B981')); ?>;"></div>
                            </div>
                            <span class="cell-sub"><?php echo number_format($share, 1); ?>%</span>
                        </div>
                    </td>
                    <td class="text-end"><span class="badge <?php echo $bucketPar > 10 ? 'badge-red' : ($bucketPar > 2 ? 'badge-amber' : 'badge-green'); ?>">PAR <?php echo number_format($bucketPar, 2); ?>%</span></td>
                </tr>
            <?php endforeach; ?>
            <tr class="table-light fw-bold">
                <td>Total / Overall PAR</td>
                <td class="text-end"><?php echo $activeCount; ?></td>
                <td class="text-end"><?php echo Helpers::money($totalOut); ?></td>
                <td class="text-end">100%</td>
                <td class="text-end"><span class="badge <?php echo $parRatio > 10 ? 'badge-red' : ($parRatio > 5 ? 'badge-amber' : 'badge-green'); ?>">PAR <?php echo number_format($parRatio, 2); ?>%</span></td>
            </tr>
            </tbody>
        </table>
    </div>
</div>

<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-triangle-exclamation me-2" style="color:var(--red);"></i>Delinquent Loans Detail</h6></div>
    <div class="card-body">
        <table class="table table-hover mb-0" data-datatable>
            <thead><tr><th>Loan</th><th>Customer</th><th>Days Overdue</th><th class="text-end">Outstanding</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php
            $delinquent = [];
            foreach ($buckets as $bk) { if ($bk['min'] < 1) continue; $delinquent = array_merge($delinquent, $bk['loans']); }
            foreach ($delinquent as $l): ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($l['loan_code']); ?></td>
                    <td><?php echo Helpers::e($l['first_name'] . ' ' . $l['last_name']); ?></td>
                    <td><span class="badge badge-<?php echo (int)$l['days_overdue'] >= 90 ? 'red' : ((int)$l['days_overdue'] >= 30 ? 'amber' : 'blue'); ?>"><?php echo (int)$l['days_overdue']; ?> days</span></td>
                    <td class="text-end fw-semibold text-danger"><?php echo Helpers::money($l['outstanding']); ?></td>
                    <td><span class="badge badge-<?php echo $l['status'] === 'defaulted' ? 'red' : 'amber'; ?>"><?php echo Helpers::e(ucfirst($l['status'])); ?></span></td>
                    <td class="text-end">
                        <a href="loan-details.php?id=<?php echo (int)$l['loan_id']; ?>" class="btn btn-sm btn-light border" title="View loan"><i class="fa-solid fa-eye"></i></a>
                        <a href="collections.php?loan_id=<?php echo (int)$l['loan_id']; ?>" class="btn btn-sm btn-primary" title="Collect"><i class="fa-solid fa-money-bill-transfer"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$delinquent): ?><tr><td colspan="6" class="table-empty"><i class="fa-regular fa-circle-check me-2"></i>No delinquent loans — portfolio is healthy.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>