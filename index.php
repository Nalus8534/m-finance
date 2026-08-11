<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'cashier', 'manager', 'hr']);

$page_title = 'Dashboard';
$stats = DashboardService::stats();
$currency = SettingsService::currency();
$hour = (int)date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Dashboard</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item active">Home</li>
            </ol>
        </nav>
    </div>
    <div>
        <span class="badge badge-teal"><i class="fa-solid fa-calendar-day me-1"></i><?php echo date('l, d F Y'); ?></span>
    </div>
</div>

<!-- Welcome -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="card welcome-panel">
            <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-2 py-3">
                <div class="d-flex align-items-center gap-3">
                    <span class="avatar avatar-lg"><?php echo Helpers::initials($_SESSION['first_name'] ?? 'U', $_SESSION['last_name'] ?? ''); ?></span>
                    <div>
                        <div class="text-muted" style="font-size:.75rem;font-weight:600;"><?php echo $greeting; ?>,</div>
                        <h5 class="mb-0" style="font-weight:800;"><?php echo Helpers::e(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')); ?></h5>
                        <span class="badge badge-teal mt-1"><i class="fa-solid fa-shield-halved me-1"></i><?php echo Helpers::e(Helpers::roleLabel($_SESSION['role'] ?? '')); ?> Account</span>
                    </div>
                </div>
                <div class="text-end">
                    <div class="text-muted" style="font-size:.72rem;"><i class="fa-solid fa-arrow-trend-up me-1"></i>Outstanding Portfolio</div>
                    <strong style="font-size:1.2rem;"><?php echo Helpers::e($currency); ?> <?php echo Helpers::money($stats['outstanding'] ?? 0); ?></strong>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Core metrics (floating stat cards) -->
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="customers.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Total Customers</div>
                    <div class="stat-value"><?php echo Helpers::number($stats['total_customers']); ?></div>
                    <div class="stat-sub">Registered clients</div>
                </div>
                <span class="stat-icon teal"><i class="fa-solid fa-users"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="loans.php?status=active">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Active Loans</div>
                    <div class="stat-value"><?php echo Helpers::number($stats['active_loans']); ?></div>
                    <div class="stat-sub">Disbursed &amp; running</div>
                </div>
                <span class="stat-icon navy" style="background:var(--accent-100);color:var(--accent-700);"><i class="fa-solid fa-hand-holding-dollar"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="loans.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Total Disbursed</div>
                    <div class="stat-value"><?php echo Helpers::e($currency); ?> <?php echo Helpers::moneyShort($stats['total_disbursed']); ?></div>
                    <div class="stat-sub">All-time disbursements</div>
                </div>
                <span class="stat-icon green"><i class="fa-solid fa-sack-dollar"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="income-reports.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Total Income</div>
                    <div class="stat-value"><?php echo Helpers::e($currency); ?> <?php echo Helpers::moneyShort($stats['total_income']); ?></div>
                    <div class="stat-sub">Verified + reconciled</div>
                </div>
                <span class="stat-icon amber"><i class="fa-solid fa-arrow-trend-up"></i></span>
            </div>
        </a>
    </div>
</div>

<!-- Risk & collections -->
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="par-report.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label" style="color:var(--red);">Portfolio at Risk 30+</div>
                    <div class="stat-value" style="color:var(--red);"><?php echo Helpers::percent($stats['par_ratio']); ?></div>
                    <div class="stat-sub" style="color:var(--red);"><?php echo Helpers::e($currency); ?> <?php echo Helpers::money($stats['par_amount']); ?></div>
                </div>
                <span class="stat-icon red"><i class="fa-solid fa-triangle-exclamation"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="collections.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Collection Rate</div>
                    <div class="stat-value"><?php echo Helpers::percent($stats['collection_rate']); ?></div>
                    <div class="stat-sub">This month</div>
                </div>
                <span class="stat-icon blue"><i class="fa-solid fa-chart-simple"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="overdue-loans.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label" style="color:var(--red);">Overdue Loans</div>
                    <div class="stat-value" style="color:var(--red);"><?php echo Helpers::number($stats['overdue_loans']); ?></div>
                    <div class="stat-sub" style="color:var(--red);"><?php echo Helpers::e($currency); ?> <?php echo Helpers::money($stats['overdue_amount']); ?></div>
                </div>
                <span class="stat-icon red"><i class="fa-solid fa-bell"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="collections.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Today's Collections</div>
                    <div class="stat-value"><?php echo Helpers::e($currency); ?> <?php echo Helpers::money($stats['today_collections']); ?></div>
                    <div class="stat-sub">Month: <?php echo Helpers::e($currency); ?> <?php echo Helpers::moneyShort($stats['month_collections']); ?></div>
                </div>
                <span class="stat-icon green"><i class="fa-solid fa-money-bill-wave"></i></span>
            </div>
        </a>
    </div>
</div>

<!-- Applications & products -->
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="loan-applications.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Loan Applications</div>
                    <div class="stat-value"><?php echo Helpers::number($stats['applications']['total']); ?></div>
                    <div class="stat-sub">
                        <span style="color:var(--amber);">Pending <?php echo Helpers::number($stats['applications']['pending']); ?></span>
                        &nbsp;·&nbsp; Approved <?php echo Helpers::number($stats['applications']['approved']); ?>
                    </div>
                </div>
                <span class="stat-icon amber"><i class="fa-solid fa-file-signature"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="income-reports.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Interest &amp; Penalty Earned</div>
                    <div class="stat-value"><?php echo Helpers::e($currency); ?> <?php echo Helpers::moneyShort($stats['total_interest'] + $stats['total_penalty']); ?></div>
                    <div class="stat-sub">Interest <?php echo Helpers::e($currency); ?> <?php echo Helpers::moneyShort($stats['total_interest']); ?> · Penalty <?php echo Helpers::moneyShort($stats['total_penalty']); ?></div>
                </div>
                <span class="stat-icon navy" style="background:var(--accent-100);color:var(--accent-700);"><i class="fa-solid fa-percent"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="loan-products.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Active Products</div>
                    <div class="stat-value"><?php echo Helpers::number($stats['active_products']); ?></div>
                    <div class="stat-sub">Avg loan size <?php echo Helpers::e($currency); ?> <?php echo Helpers::moneyShort($stats['avg_loan_size']); ?></div>
                </div>
                <span class="stat-icon blue"><i class="fa-solid fa-boxes-stacked"></i></span>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card" href="due-payments.php">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Due Today</div>
                    <div class="stat-value"><?php echo Helpers::number($stats['today_due_count']); ?></div>
                    <div class="stat-sub"><?php echo Helpers::e($currency); ?> <?php echo Helpers::money($stats['today_due_amount']); ?></div>
                </div>
                <span class="stat-icon teal"><i class="fa-solid fa-calendar-check"></i></span>
            </div>
        </a>
    </div>
</div>

<!-- Quick actions + attention -->
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="card-title"><i class="fa-solid fa-bolt me-2" style="color:var(--accent-600);"></i>Quick Actions</h6>
            </div>
            <div class="card-body">
                <div class="row g-2">
                    <div class="col-sm-6 col-lg-3">
                        <a href="loan-applications.php" class="btn btn-outline-primary w-100"><i class="fa-solid fa-file-circle-plus me-1"></i>New Application</a>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <a href="collections.php" class="btn btn-outline-primary w-100"><i class="fa-solid fa-money-bill-transfer me-1"></i>Record Payment</a>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <a href="customers.php" class="btn btn-outline-primary w-100"><i class="fa-solid fa-user-plus me-1"></i>Add Customer</a>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <a href="reports.php" class="btn btn-outline-primary w-100"><i class="fa-solid fa-print me-1"></i>Reports</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="card-title"><i class="fa-solid fa-bell me-2" style="color:var(--accent-600);"></i>Needs Your Attention</h6>
            </div>
            <div class="card-body py-2">
                <ul class="list-unstyled mb-0">
                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span><i class="fa-solid fa-file-signature me-2" style="color:var(--amber);"></i>Pending applications</span>
                        <span class="badge badge-amber"><?php echo Helpers::number($stats['applications']['pending']); ?></span>
                    </li>
                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span><i class="fa-solid fa-check-double me-2" style="color:var(--green);"></i>Approved — awaiting disbursement</span>
                        <span class="badge badge-green"><?php echo Helpers::number($stats['applications']['approved']); ?></span>
                    </li>
                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span><i class="fa-solid fa-bell me-2" style="color:var(--red);"></i>Overdue loans</span>
                        <span class="badge badge-red"><?php echo Helpers::number($stats['overdue_loans']); ?></span>
                    </li>
                    <li class="d-flex justify-content-between align-items-center py-2">
                        <span><i class="fa-solid fa-calendar-check me-2" style="color:var(--accent-600);"></i>Installments due today</span>
                        <span class="badge badge-teal"><?php echo Helpers::number($stats['today_due_count']); ?></span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>