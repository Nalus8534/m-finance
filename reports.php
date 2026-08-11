<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole();

$page_title = 'Report Center';

/* period presets for the run-report controls */
$presets = [
    '7d'    => ['Today - 7 days', date('Y-m-d', strtotime('-7 days')), date('Y-m-d')],
    '30d'   => ['Last 30 days', date('Y-m-d', strtotime('-30 days')), date('Y-m-d')],
    '90d'   => ['Last 90 days', date('Y-m-d', strtotime('-90 days')), date('Y-m-d')],
    'ytd'   => ['Year to date', date('Y-01-01'), date('Y-m-d')],
    'all'   => ['All time', '2020-01-01', date('Y-m-d')],
];
$from = $_GET['from'] ?? $presets['30d'][1];
$to = $_GET['to'] ?? date('Y-m-d');

$monthStart = date('Y-m-01');
$incomeMonth = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM income WHERE income_date BETWEEN '$monthStart' AND '$to' AND status IN ('verified','reconciled')")->fetch_row()[0];
$expenseMonth = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN '$monthStart' AND '$to' AND status IN ('approved','paid')")->fetch_row()[0];
$disbursed = (float)$conn->query("SELECT COALESCE(SUM(disbursed_amount),0) FROM loans")->fetch_row()[0];
$outstanding = (float)$conn->query("SELECT COALESCE(SUM(principal_due - principal_paid),0) FROM repayment_schedule")->fetch_row()[0];

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Report Center</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Report Center</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-calendar-range me-2" style="color:var(--accent-600);"></i>Report Period</h6></div>
            <div class="card-body">
                <form method="get" action="reports.php" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Preset</label>
                        <select class="form-select" id="periodPreset">
                            <option value="">CustomÃ¦</option>
                            <?php foreach ($presets as $key => $p): ?>
                                <option value="<?php echo $p[1] . '|' . $p[2]; ?>"><?php echo $p[0]; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3"><label class="form-label">From</label><input type="date" class="form-control" name="from" id="fromDate" value="<?php echo $from; ?>"></div>
                    <div class="col-md-3"><label class="form-label">To</label><input type="date" class="form-control" name="to" id="toDate" value="<?php echo $to; ?>"></div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary w-100"><i class="fa-solid fa-play me-1"></i>Set Period</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-gauge-high me-2" style="color:var(--accent-600);"></i>At a Glance</h6></div>
            <div class="card-body d-flex flex-column justify-content-center gap-2">
                <div class="row text-center g-1">
                    <div class="col-4"><div class="stat-mini"><span class="k">This month</span><span class="v green"><?php echo Helpers::moneyShort($incomeMonth); ?></span></div></div>
                    <div class="col-4"><div class="stat-mini"><span class="k">Expenses</span><span class="v red"><?php echo Helpers::moneyShort($expenseMonth); ?></span></div></div>
                    <div class="col-4"><div class="stat-mini"><span class="k">Net</span><span class="v" style="color:var(--accent-600);"><?php echo Helpers::moneyShort($incomeMonth - $expenseMonth); ?></span></div></div>
                </div>
                <div class="row text-center g-1">
                    <div class="col-6"><div class="stat-mini"><span class="k">Portfolio disbursed</span><span class="v"><?php echo Helpers::moneyShort($disbursed); ?></span></div></div>
                    <div class="col-6"><div class="stat-mini"><span class="k">Outstanding</span><span class="v"><?php echo Helpers::moneyShort($outstanding); ?></span></div></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <?php
    $cards = [
        'financial' => ['Financial Reports', 'financial-reports.php', 'fa-scale-balanced',
            'Income vs expenses, net position and category breakdown for the selected period.',
            ['admin', 'manager']],
        'portfolio' => ['Loan Portfolio', 'portfolio-reports.php', 'fa-folder-tree',
            'Portfolio by product, status distribution and outstanding principal.',
            ['admin', 'manager']],
        'par'       => ['PAR Report', 'par-report.php', 'fa-percent',
            'Portfolio at Risk by aging bucket — current, 1“30, 31“60, 61“90, 90+ days.',
            ['admin', 'manager', 'loan_officer']],
        'income'    => ['Income Report', 'income-reports.php', 'fa-arrow-trend-up',
            'Income transactions grouped by category, with shares of total.',
            ['admin', 'manager']],
        'expense'   => ['Expense Report', 'expense-reports.php', 'fa-arrow-trend-down',
            'Expense transactions grouped by category, against budget.',
            ['admin', 'manager']],
        'collections'=> ['Collections Summary', 'financial-reports.php#collections-gutter', 'fa-money-bill-transfer',
            'Principal, interest and penalty collected in the period.',
            ['admin', 'cashier', 'manager']],
    ];
    foreach ($cards as $key => $c):
        if (!in_array($_SESSION['role'] ?? '', $c[4], true)) continue;
    ?>
    <div class="col-md-6 col-xl-4">
        <a href="<?php echo $c[1]; ?>?from=<?php echo $from; ?>&to=<?php echo $to; ?>" class="report-card" style="display:block;">
            <div class="card h-100 report-hover">
                <div class="card-body d-flex align-items-start gap-3">
                    <div class="report-icon"><i class="fa-solid <?php echo $c[2]; ?>"></i></div>
                    <div>
                        <h6 class="mb-1"><?php echo $c[0]; ?></h6>
                        <p class="text-muted small mb-0" style="max-width:340px;"><?php echo $c[3]; ?></p>
                        <span class="text-accent small mt-2 d-inline-block"><i class="fa-solid fa-arrow-right me-1"></i>Open report</span>
                    </div>
                </div>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<?php include 'includes/footer.php'; ?>