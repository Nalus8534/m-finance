<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager']);

$page_title = 'Customer Analysis';

/* funnel of applications still in analysis or awaiting approval */
$rows = $conn->query(
    "SELECT a.*, c.first_name AS c_first, c.last_name AS c_last, c.phone_number,
            p.product_name,
            (SELECT COUNT(*) FROM balance_sheet bs WHERE bs.application_id = a.application_id) AS has_bs,
            (SELECT COUNT(*) FROM cash_flow_analysis cf WHERE cf.application_id = a.application_id) AS has_cf,
            (SELECT COUNT(*) FROM collateral co WHERE co.application_id = a.application_id) AS has_co,
            (SELECT COUNT(*) FROM credit_committee v WHERE v.application_id = a.application_id) AS votes
     FROM loan_applications a
     JOIN customers c ON c.customer_id = a.customer_id
     JOIN loan_products p ON p.product_id = a.product_id
     WHERE a.status IN ('pending', 'analyzed')
     ORDER BY a.application_id DESC"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Customer Analysis</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Customer Analysis</li>
            </ol>
        </nav>
    </div>
    <a href="loan-applications.php" class="btn btn-primary"><i class="fa-solid fa-file-circle-plus me-1"></i>New Application</a>
</div>

<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr>
                <th>Application</th>
                <th>Customer</th>
                <th>Product</th>
                <th>Amount</th>
                <th>Analysis Kit</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $a): $complete = ($a['has_bs'] && $a['has_cf'] && $a['has_co']) ? 1 : 0; ?>
                <tr>
                    <td>
                        <div class="cell-main"><?php echo Helpers::e($a['application_code']); ?></div>
                        <div class="cell-sub"><?php echo Helpers::dateFmt($a['application_date']); ?></div>
                    </td>
                    <td>
                        <div class="cell-main"><?php echo Helpers::e($a['c_first'] . ' ' . $a['c_last']); ?></div>
                        <div class="cell-sub"><?php echo Helpers::e($a['phone_number']); ?></div>
                    </td>
                    <td class="cell-sub"><?php echo Helpers::e($a['product_name']); ?></td>
                    <td><?php echo Helpers::money($a['amount_requested']); ?></td>
                    <td>
                        <span class="badge <?php echo $a['has_bs'] ? 'badge-green' : 'badge-gray'; ?>" title="Balance sheet">BS</span>
                        <span class="badge <?php echo $a['has_cf'] ? 'badge-green' : 'badge-gray'; ?>" title="Cash flow">CF</span>
                        <span class="badge <?php echo $a['has_co'] ? 'badge-green' : 'badge-gray'; ?>" title="Collateral">CO</span>
                        <span class="badge <?php echo $a['votes'] > 0 ? 'badge-green' : 'badge-gray'; ?>" title="Committee votes"><?php echo (int)$a['votes']; ?>V</span>
                    </td>
                    <td><?php echo Helpers::badge($a['status']); ?></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm" role="group">
                            <a href="analytics.php?id=<?php echo (int)$a['application_id']; ?>" class="btn btn-<?php echo $complete && $a['status'] === 'pending' ? 'warning' : 'primary'; ?>">
                                <?php echo $complete && $a['status'] === 'pending' ? '<i class="fa-solid fa-flag-checkered me-1"></i>Awaiting Mark Analyzed' : '<i class="fa-solid fa-magnifying-glass-chart me-1"></i>Analyze'; ?>
                            </a>
                            <a href="loan-application-details.php?id=<?php echo (int)$a['application_id']; ?>" class="btn btn-light border"><i class="fa-solid fa-eye"></i></a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="table-empty"><i class="fa-regular fa-folder-open mb-2 d-block" style="font-size:1.8rem;"></i>No applications awaiting analysis</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>