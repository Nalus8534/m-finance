<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager', 'cashier']);

$page_title = 'Loan Applications';

/* —— create ———————————————————————————————————————————————————— */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $customerId = (int)$_POST['customer_id'];
    $productId  = (int)$_POST['product_id'];

    // loan cycle = previous loans + 1
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM loans WHERE customer_id = ?");
    $stmt->bind_param('i', $customerId);
    $stmt->execute();
    $cycle = (int)$stmt->get_result()->fetch_assoc()['c'] + 1;

    $code = 'APP' . date('YmdHis') . rand(10, 99);
    $stmt = $conn->prepare(
        "INSERT INTO loan_applications (application_code, customer_id, product_id, loan_officer_id,
            amount_requested, purpose, term_months, interest_rate, application_date, loan_cycle)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $officeId = (int)$_POST['loan_officer_id'];
    $amount = (float)$_POST['amount_requested'];
    $term = (int)$_POST['term_months'];
    $rate = (float)$_POST['interest_rate'];
    $purpose = $_POST['purpose'] ?? '';
    $appDate = $_POST['application_date'] ?: date('Y-m-d');
    $stmt->bind_param(
        'siiidssdsi',
        $code, $customerId, $productId, $officeId,
        $amount, $purpose,
        $term, $rate,
        $appDate, $cycle
    );
    $stmt->execute();
    $appId = $conn->insert_id;

    logAudit(currentUserId(), 'CREATE_APPLICATION', 'loan_applications', $appId, null, ['code' => $code]);
    flash('success', 'Loan application ' . $code . ' created. Proceed to analysis.');
    redirect('analytics.php?id=' . $appId);
}

/* —— data —————————————————————————————————————————————————————— */
$statusFilter = $_GET['status'] ?? '';
$where = "WHERE 1";
$params = [];
$types = '';
if (in_array($statusFilter, ['pending', 'analyzed', 'approved', 'rejected', 'disbursed'], true)) {
    $where .= " AND a.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}
$customerIdFilter = (int)($_GET['customer_id'] ?? 0);
if ($customerIdFilter > 0) {
    $where .= " AND a.customer_id = ?";
    $params[] = $customerIdFilter;
    $types .= 'i';
}

$sql = "SELECT a.*, c.first_name AS c_first, c.last_name AS c_last, c.phone_number AS c_phone,
            p.product_name, u.first_name AS o_first, u.last_name AS o_last
        FROM loan_applications a
        JOIN customers c ON c.customer_id = a.customer_id
        JOIN loan_products p ON p.product_id = a.product_id
        LEFT JOIN users u ON u.user_id = a.loan_officer_id
        $where
        ORDER BY a.application_id DESC";

$stmt = $conn->prepare($sql);
if ($types) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$customers = $conn->query("SELECT customer_id, first_name, last_name, phone_number, customer_code FROM customers ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);
$products  = $conn->query("SELECT * FROM loan_products WHERE is_active = 1 ORDER BY product_name")->fetch_all(MYSQLI_ASSOC);
$officers  = $conn->query("SELECT user_id, first_name, last_name FROM users WHERE role IN ('loan_officer','manager','admin') AND is_active = 1 ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Loan Applications</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Loan Applications</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <select class="form-select form-select-sm" style="width:auto;" onchange="location.href='loan-applications.php?status='+this.value">
            <option value="">All statuses</option>
            <?php foreach (['pending' => 'Pending', 'analyzed' => 'Analyzed', 'approved' => 'Approved', 'rejected' => 'Rejected', 'disbursed' => 'Disbursed'] as $k => $v): ?>
                <option value="<?php echo $k; ?>" <?php echo $statusFilter === $k ? 'selected' : ''; ?>><?php echo $v; ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#applicationModal" onclick="openCreate()">
            <i class="fa-solid fa-file-circle-plus me-1"></i>New Application
        </button>
    </div>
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
                <th>Term</th>
                <th>Officer</th>
                <th>Date</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($applications as $a): ?>
                <tr>
                    <td>
                        <div class="cell-main"><?php echo Helpers::e($a['application_code']); ?></div>
                        <div class="cell-sub">Cycle <?php echo (int)$a['loan_cycle']; ?></div>
                    </td>
                    <td>
                        <div class="cell-main"><?php echo Helpers::e($a['c_first'] . ' ' . $a['c_last']); ?></div>
                        <div class="cell-sub"><?php echo Helpers::e($a['c_phone']); ?></div>
                    </td>
                    <td class="cell-sub"><?php echo Helpers::e($a['product_name']); ?></td>
                    <td class="fw-semibold"><?php echo Helpers::money($a['amount_requested']); ?></td>
                    <td><?php echo (int)$a['term_months']; ?> mo</td>
                    <td class="cell-sub"><?php echo Helpers::e(trim(($a['o_first'] ?? '') . ' ' . ($a['o_last'] ?? '')) ?: '—'); ?></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($a['application_date']); ?></td>
                    <td><?php echo Helpers::badge($a['status']); ?></td>
                    <td class="text-end">
                        <a href="loan-application-details.php?id=<?php echo (int)$a['application_id']; ?>" class="btn btn-sm btn-light border"><i class="fa-solid fa-eye"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$applications): ?>
                <tr><td colspan="9" class="table-empty"><i class="fa-regular fa-folder-open mb-2 d-block" style="font-size:1.8rem;"></i>No applications found</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create modal -->
<div class="modal fade" id="applicationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" id="applicationForm">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="selected_rate" id="selectedRate">
                <div class="modal-header">
                    <h5 class="modal-title">New Loan Application</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Customer <span class="required-star">*</span></label>
                            <select class="form-select" name="customer_id" id="app_customer" required>
                                <option value="">— Select customer —</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?php echo (int)$c['customer_id']; ?>" <?php echo $customerIdFilter === (int)$c['customer_id'] ? 'selected' : ''; ?>>
                                        <?php echo Helpers::e($c['first_name'] . ' ' . $c['last_name'] . ' (' . $c['customer_code'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Product <span class="required-star">*</span></label>
                            <select class="form-select" name="product_id" id="app_product" onchange="onProductChange()" required>
                                <option value="">— Select product —</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?php echo (int)$p['product_id']; ?>"
                                            data-rate="<?php echo $p['interest_rate']; ?>"
                                            data-max="<?php echo $p['max_amount']; ?>">
                                        <?php echo Helpers::e($p['product_name']); ?> (<?php echo rtrim(rtrim(number_format($p['interest_rate'], 2), '0'), '.'); ?>%)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Amount Requested (<?php echo Helpers::e(SettingsService::currency()); ?>) <span class="required-star">*</span></label>
                            <input type="number" class="form-control" name="amount_requested" id="app_amount" step="0.01" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Term (months) <span class="required-star">*</span></label>
                            <input type="number" class="form-control" name="term_months" id="app_term" step="1" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Interest Rate (%) <span class="required-star">*</span></label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="interest_rate" id="app_rate" step="0.01" min="0" required>
                                <button type="button" class="btn btn-light border" title="Use product rate" onclick="document.getElementById('app_rate').value = document.getElementById('selectedRate').value">Use product</button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Loan Officer <span class="required-star">*</span></label>
                            <select class="form-select" name="loan_officer_id" required>
                                <option value="">— Select officer —</option>
                                <?php foreach ($officers as $o): ?>
                                    <option value="<?php echo (int)$o['user_id']; ?>" <?php echo (int)$o['user_id'] === currentUserId() ? 'selected' : ''; ?>>
                                        <?php echo Helpers::e($o['first_name'] . ' ' . $o['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Application Date</label>
                            <input type="date" class="form-control" name="application_date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Purpose of Loan</label>
                            <textarea class="form-control" name="purpose" rows="2" placeholder="e.g. Working capital restock for the shop"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-file-circle-plus me-1"></i>Create &amp; Start Analysis</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openCreate() {
    document.getElementById('applicationForm').reset();
    var cid = <?php echo $customerIdFilter ?: 0; ?>;
    if (cid) document.getElementById('app_customer').value = cid;
}

function onProductChange() {
    var sel = document.getElementById('app_product');
    var opt = sel.options[sel.selectedIndex];
    if (opt && opt.dataset.rate !== undefined) {
        document.getElementById('selectedRate').value = opt.dataset.rate;
        document.getElementById('app_rate').value = opt.dataset.rate;
    }
}
</script>

<?php include 'includes/footer.php'; ?>