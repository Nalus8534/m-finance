<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier']);

$page_title = 'Loans';

$statusFilter = $_GET['status'] ?? '';
$where = "WHERE 1";
$params = [];
$types = '';
if (in_array($statusFilter, ['active', 'completed', 'defaulted', 'written_off', 'pending', 'approved', 'disbursed'], true)) {
    $where .= " AND l.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$sql = "SELECT l.*, c.first_name AS c_first, c.last_name AS c_last, c.phone_number, p.product_name
        FROM loans l
        JOIN customers c ON c.customer_id = l.customer_id
        LEFT JOIN loan_products p ON p.product_id = l.product_id
        $where
        ORDER BY l.loan_id DESC";

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$loans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Loans</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Loans</li>
            </ol>
        </nav>
    </div>
    <select class="form-select form-select-sm" style="width:auto;" onchange="location.href='loans.php?status='+this.value">
        <option value="">All statuses</option>
        <?php foreach (['active' => 'Active', 'disbursed' => 'Disbursed', 'approved' => 'Approved', 'pending' => 'Pending', 'completed' => 'Completed', 'defaulted' => 'Defaulted', 'written_off' => 'Written Off'] as $k => $v): ?>
            <option value="<?php echo $k; ?>" <?php echo $statusFilter === $k ? 'selected' : ''; ?>><?php echo $v; ?></option>
        <?php endforeach; ?>
    </select>
</div>

<?php foreach ($loans as $i => $l): $outstanding = LoanService::outstanding((int)$l['loan_id']); ?>
    <?php if ($i % 4 === 0): ?><div class="row g-3 mb-3"><?php endif; ?>
    <div class="col-xl-3 col-md-6">
        <a class="stat-card h-100" href="loan-details.php?id=<?php echo (int)$l['loan_id']; ?>">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label"><?php echo Helpers::e($l['loan_code']); ?></div>
                    <div class="stat-value" style="font-size:1.15rem;"><?php echo Helpers::e($l['c_first'] . ' ' . $l['c_last']); ?></div>
                    <div class="stat-sub mt-1"><?php echo Helpers::e($l['product_name'] ?: ''); ?><br>Outstanding: <?php echo Helpers::money($outstanding); ?> · Paid: <?php echo Helpers::money($l['total_amount_payable'] - $outstanding); ?></div>
                </div>
                <?php echo Helpers::badge($l['status']); ?>
            </div>
        </a>
    </div>
    <?php if ($i % 4 === 3 || $i === count($loans) - 1): ?></div><?php endif; ?>
<?php endforeach; ?>

<?php if (!$loans): ?>
    <div class="card"><div class="card-body text-center py-5">
        <i class="fa-regular fa-folder-open mb-2 d-block" style="font-size:2.2rem;color:var(--text-faint);"></i>
        <p class="text-muted mb-0">No loans found<?php echo $statusFilter ? ' with status "' . Helpers::e($statusFilter) . '"' : ''; ?>.</p>
    </div></div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>