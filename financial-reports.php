<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager']);

$page_title = 'Financial Reports';

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$f = $conn->real_escape_string($from);
$t = $conn->real_escape_string($to);

/* current period vs previous equal-length period */
$len = max(1, (int)((strtotime($to) - strtotime($from)) / 86400));
$prevTo = date('Y-m-d', strtotime($from) - 86400);
$prevFrom = date('Y-m-d', strtotime($prevTo) - $len * 86400);

$income = $conn->query("SELECT COALESCE(SUM(amount),0) a FROM income WHERE income_date BETWEEN '$f' AND '$t' AND status IN ('verified','reconciled')")->fetch_row()[0];
$expense = $conn->query("SELECT COALESCE(SUM(amount),0) a FROM expenses WHERE expense_date BETWEEN '$f' AND '$t' AND status IN ('approved','paid')")->fetch_row()[0];
$prevIncome = $conn->query("SELECT COALESCE(SUM(amount),0) a FROM income WHERE income_date BETWEEN '$prevFrom' AND '$prevTo' AND status IN ('verified','reconciled')")->fetch_row()[0];
$prevExpense = $conn->query("SELECT COALESCE(SUM(amount),0) a FROM expenses WHERE expense_date BETWEEN '$prevFrom' AND '$prevTo' AND status IN ('approved','paid')")->fetch_row()[0];

$interestCollected = (float)$conn->query("SELECT COALESCE(SUM(interest_amount),0) FROM collection_transactions WHERE payment_date BETWEEN '$f' AND '$t'")->fetch_row()[0];
$penaltyCollected = (float)$conn->query("SELECT COALESCE(SUM(penalty_amount),0) FROM collection_transactions WHERE payment_date BETWEEN '$f' AND '$t'")->fetch_row()[0];
$principalCollected = (float)$conn->query("SELECT COALESCE(SUM(principal_amount),0) FROM collection_transactions WHERE payment_date BETWEEN '$f' AND '$t'")->fetch_row()[0];

$incomeByCat = $conn->query(
    "SELECT ic.category_code, ic.category_name, COALESCE(SUM(i.amount),0) AS total, COUNT(i.income_id) AS cnt
     FROM income_categories ic
     LEFT JOIN income i ON i.category_id = ic.category_id AND i.income_date BETWEEN '$f' AND '$t' AND i.status IN ('verified','reconciled')
     GROUP BY ic.category_id ORDER BY total DESC"
)->fetch_all(MYSQLI_ASSOC);

$expenseByCat = $conn->query(
    "SELECT ec.category_code, ec.category_name, ec.budget_amount, COALESCE(SUM(e.amount),0) AS total, COUNT(e.expense_id) AS cnt
     FROM expense_categories ec
     LEFT JOIN expenses e ON e.category_id = ec.category_id AND e.expense_date BETWEEN '$f' AND '$t' AND e.status IN ('approved','paid')
     GROUP BY ec.category_id ORDER BY total DESC"
)->fetch_all(MYSQLI_ASSOC);

$recentIncome = $conn->query(
    "SELECT i.*, ic.category_name FROM income i JOIN income_categories ic ON ic.category_id = i.category_id
     WHERE i.income_date BETWEEN '$f' AND '$t' AND i.status IN ('verified','reconciled')
     ORDER BY i.income_date DESC, i.income_id DESC LIMIT 25"
)->fetch_all(MYSQLI_ASSOC);

$recentExpense = $conn->query(
    "SELECT e.*, ec.category_name FROM expenses e JOIN expense_categories ec ON ec.category_id = e.category_id
     WHERE e.expense_date BETWEEN '$f' AND '$t' AND e.status IN ('approved','paid')
     ORDER BY e.expense_date DESC, e.expense_id DESC LIMIT 25"
)->fetch_all(MYSQLI_ASSOC);

$net = (float)$income - (float)$expense;
$pct = fn(float $part, float $total): string => $total > 0 ? number_format(($part / $total) * 100, 1) : '0';

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Financial Reports</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="reports.php">Report Center</a></li>
                <li class="breadcrumb-item active">Financial Reports</li>
            </ol>
        </nav>
    </div>
    <form method="get" action="financial-reports.php" class="d-flex gap-2 align-items-center">
        <input type="date" class="form-control form-control-sm" name="from" value="<?php echo $from; ?>" style="width:auto;">
        <span class="text-muted small">to</span>
        <input type="date" class="form-control form-control-sm" name="to" value="<?php echo $to; ?>" style="width:auto;">
        <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-play me-1"></i>Run</button>
        <a href="reports.php" class="btn btn-sm btn-light border"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
    </form>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-arrow-trend-up"></i></div><div><span class="stat-label">Total Income</span><span class="stat-value"><?php echo Helpers::money($income); ?></span><small class="stat-sub">prev <?php echo $pct((float)$income - (float)$prevIncome, $prevIncome ?: 1); ?>% vs prior period</small></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon red"><i class="fa-solid fa-arrow-trend-down"></i></div><div><span class="stat-label">Total Expenses</span><span class="stat-value"><?php echo Helpers::money($expense); ?></span><small class="stat-sub">prev <?php echo $pct((float)$expense - (float)$prevExpense, $prevExpense ?: 1); ?>% vs prior period</small></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon accent"><i class="fa-solid fa-scale-balanced"></i></div><div><span class="stat-label">Net Position</span><span class="stat-value <?php echo $net >= 0 ? 'text-success' : 'text-danger'; ?>"><?php echo Helpers::money($net); ?></span><small class="stat-sub">income minus expenses</small></div></div></div>
</div>

<div class="card table-card mb-3" id="collections-gutter">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-money-bill-transfer me-2" style="color:var(--accent-600);"></i>Collections Breakdown (<?php echo Helpers::dateFmt($from); ?> → <?php echo Helpers::dateFmt($to); ?>)</h6></div>
    <div class="card-body">
        <div class="row g-2 text-center">
            <div class="col-4"><div class="stat-mini"><span class="k">Principal</span><span class="v"><?php echo Helpers::money($principalCollected); ?></span></div></div>
            <div class="col-4"><div class="stat-mini"><span class="k">Interest</span><span class="v"><?php echo Helpers::money($interestCollected); ?></span></div></div>
            <div class="col-4"><div class="stat-mini"><span class="k">Penalty</span><span class="v"><?php echo Helpers::money($penaltyCollected); ?></span></div></div>
        </div>
        <div class="progress mt-3" style="height:8px;border-radius:1px;">
            <?php $totCol = $principalCollected + $interestCollected + $penaltyCollected; if ($totCol > 0): ?>
            <div class="progress-bar" style="width:<?php echo $principalCollected / $totCol * 100; ?>%;background:#0F766E;"></div>
            <div class="progress-bar" style="width:<?php echo $interestCollected / $totCol * 100; ?>%;background:#38BDF8;"></div>
            <div class="progress-bar" style="width:<?php echo $penaltyCollected / $totCol * 100; ?>%;background:#EF4444;"></div>
            <?php endif; ?>
        </div>
        <div class="d-flex gap-3 mt-2 small text-muted">
            <span><i class="fa-solid fa-circle me-1" style="color:#0F766E;font-size:.6rem;"></i>Principal</span>
            <span><i class="fa-solid fa-circle me-1" style="color:#38BDF8;font-size:.6rem;"></i>Interest</span>
            <span><i class="fa-solid fa-circle me-1" style="color:#EF4444;font-size:.6rem;"></i>Penalty</span>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card table-card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-arrow-trend-up me-2" style="color:var(--green);"></i>Income by Category</h6></div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Category</th><th class="text-end">Count</th><th class="text-end">Amount</th><th class="text-end" style="width:90px;">Share</th></tr></thead>
                    <tbody>
                    <?php foreach ($incomeByCat as $r): ?>
                        <tr>
                            <td><span class="cell-main"><?php echo Helpers::e($r['category_name']); ?></span><span class="cell-sub d-block"><?php echo Helpers::e($r['category_code']); ?></span></td>
                            <td class="text-end cell-sub"><?php echo (int)$r['cnt']; ?></td>
                            <td class="text-end fw-semibold"><?php echo Helpers::money($r['total']); ?></td>
                            <td class="text-end"><span class="badge accent-soft"><?php echo $pct((float)$r['total'], (float)$income); ?>%</span></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="table-light fw-bold"><td>Total</td><td class="text-end"></td><td class="text-end"><?php echo Helpers::money($income); ?></td><td></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card table-card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-arrow-trend-down me-2" style="color:var(--red);"></i>Expenses by Category</h6></div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Category</th><th class="text-end">Count</th><th class="text-end">Amount</th><th class="text-end" style="width:110px;">vs Budget</th></tr></thead>
                    <tbody>
                    <?php foreach ($expenseByCat as $r): ?>
                        <tr>
                            <td><span class="cell-main"><?php echo Helpers::e($r['category_name']); ?></span><span class="cell-sub d-block"><?php echo Helpers::e($r['category_code']); ?></span></td>
                            <td class="text-end cell-sub"><?php echo (int)$r['cnt']; ?></td>
                            <td class="text-end fw-semibold"><?php echo Helpers::money($r['total']); ?></td>
                            <td class="text-end">
                                <?php $budget = (float)$r['budget_amount']; if ($budget > 0): $used = $pct((float)$r['total'], $budget); ?>
                                <span class="badge <?php echo $used > 100 ? 'badge-red' : ($used > 80 ? 'badge-amber' : 'badge-green'); ?>"><?php echo $used; ?>%</span>
                                <?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="table-light fw-bold"><td>Total</td><td class="text-end"></td><td class="text-end"><?php echo Helpers::money($expense); ?></td><td></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card table-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="card-title mb-0"><i class="fa-solid fa-list me-2" style="color:var(--accent-600);"></i>Income Entries</h6>
                <a href="income.php" class="btn btn-sm btn-light border">Manage Income</a>
            </div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Code</th><th>Date</th><th>Category</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentIncome as $r): ?>
                        <tr><td class="cell-main"><?php echo Helpers::e($r['income_code']); ?></td><td class="cell-sub"><?php echo Helpers::dateFmt($r['income_date']); ?></td><td><?php echo Helpers::e($r['category_name']); ?></td><td class="text-end fw-semibold text-success"><?php echo Helpers::money($r['amount']); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$recentIncome): ?><tr><td colspan="4" class="table-empty">No income recorded in this period</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card table-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="card-title mb-0"><i class="fa-solid fa-list me-2" style="color:var(--accent-600);"></i>Expense Entries</h6>
                <a href="expenses.php" class="btn btn-sm btn-light border">Manage Expenses</a>
            </div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Code</th><th>Date</th><th>Category</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentExpense as $r): ?>
                        <tr><td class="cell-main"><?php echo Helpers::e($r['expense_code']); ?></td><td class="cell-sub"><?php echo Helpers::dateFmt($r['expense_date']); ?></td><td><?php echo Helpers::e($r['category_name']); ?></td><td class="text-end fw-semibold text-danger"><?php echo Helpers::money($r['amount']); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$recentExpense): ?><tr><td colspan="4" class="table-empty">No expenses recorded in this period</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>