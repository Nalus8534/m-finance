<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier', 'manager']);

$page_title = 'Receipt Lookup';

$q = trim((string)($_GET['q'] ?? ''));
$collections = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $stmt = $conn->prepare(
        "SELECT ct.*, c.first_name, c.last_name, l.loan_code
         FROM collection_transactions ct
         JOIN customers c ON c.customer_id = ct.customer_id
         JOIN loans l ON l.loan_id = ct.loan_id
         WHERE ct.payment_code LIKE ? OR l.loan_code LIKE ? OR c.phone_number LIKE ?
         ORDER BY ct.collection_id DESC"
    );
    $stmt->bind_param('sss', $like, $like, $like);
    $stmt->execute();
    $collections = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

include 'includes/header.php';
?>

<div class="page-title-box mb-3">
    <h4 class="page-title mb-1">Receipt Lookup</h4>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
            <li class="breadcrumb-item"><a href="collections.php">Collections</a></li>
            <li class="breadcrumb-item active">Receipt Lookup</li>
        </ol>
    </nav>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="receipt-lookup.php" class="row g-2 align-items-center">
            <div class="col-md-8">
                <input type="text" class="form-control" name="q" value="<?php echo Helpers::e($q); ?>"
                       placeholder="Search by payment code, loan code, or customer phoneÃ¦">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100"><i class="fa-solid fa-magnifying-glass me-1"></i>Search</button>
            </div>
        </form>
    </div>
</div>

<?php if ($q !== ''): ?>
<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr>
                <th>Receipt No</th><th>Loan</th><th>Customer</th><th>Date</th>
                <th class="text-end">Amount</th><th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($collections as $c): ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($c['payment_code']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e($c['loan_code']); ?></td>
                    <td><?php echo Helpers::e($c['first_name'] . ' ' . $c['last_name']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($c['payment_date']); ?></td>
                    <td class="text-end fw-semibold"><?php echo Helpers::money($c['amount']); ?></td>
                    <td class="text-end">
                        <a href="print-receipt.php?id=<?php echo (int)$c['collection_id']; ?>" target="_blank" class="btn btn-sm btn-primary"><i class="fa-solid fa-print me-1"></i>Receipt</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$collections): ?>
                <tr><td colspan="6" class="table-empty">No receipts match "<?php echo Helpers::e($q); ?>"</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>