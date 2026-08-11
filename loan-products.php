<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager']);

$page_title = 'Loan Products';

/* —— actions ——————————————————————————————————————————————————— */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $code = 'PROD' . date('YmdHis') . rand(100, 999);
        $stmt = $conn->prepare(
            "INSERT INTO loan_products (product_code, product_name, description, min_amount, max_amount,
                interest_rate, interest_method, min_term, max_term, term_type, repayment_frequency,
                penalty_rate, processing_fee_type, processing_fee_value, insurance_fee_type, insurance_fee_value, is_active, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)"
        );
        $pName = $_POST['product_name'];
        $pDesc = $_POST['description'] ?? '';
        $pMin = (float)$_POST['min_amount'];
        $pMax = (float)$_POST['max_amount'];
        $pRate = (float)$_POST['interest_rate'];
        $pMethod = $_POST['interest_method'];
        $pMinTerm = (float)$_POST['min_term'];
        $pMaxTerm = (float)$_POST['max_term'];
        $pTermType = $_POST['term_type'];
        $pFreq = $_POST['repayment_frequency'];
        $pPenalty = (float)$_POST['penalty_rate'];
        $pProcType = $_POST['processing_fee_type'];
        $pProcValue = (float)$_POST['processing_fee_value'];
        $pInsType = $_POST['insurance_fee_type'];
        $pInsValue = (float)$_POST['insurance_fee_value'];
        $pCreator = currentUserId();
        $stmt->bind_param(
            'sssdddsddssdsdsdi',
            $code,
            $pName, $pDesc,
            $pMin, $pMax,
            $pRate, $pMethod,
            $pMinTerm, $pMaxTerm,
            $pTermType, $pFreq,
            $pPenalty,
            $pProcType, $pProcValue,
            $pInsType, $pInsValue,
            $pCreator
        );
        $stmt->execute();
        logAudit(currentUserId(), 'CREATE_PRODUCT', 'loan_products', $conn->insert_id);
        flash('success', 'Loan product created.');
        redirect('loan-products.php');
    }

    if ($action === 'update') {
        $stmt = $conn->prepare(
            "UPDATE loan_products SET product_name = ?, description = ?, min_amount = ?, max_amount = ?,
                interest_rate = ?, interest_method = ?, min_term = ?, max_term = ?, term_type = ?,
                repayment_frequency = ?, penalty_rate = ?, processing_fee_type = ?, processing_fee_value = ?,
                insurance_fee_type = ?, insurance_fee_value = ?
             WHERE product_id = ?"
        );
        $pName = $_POST['product_name'];
        $pDesc = $_POST['description'] ?? '';
        $pMin = (float)$_POST['min_amount'];
        $pMax = (float)$_POST['max_amount'];
        $pRate = (float)$_POST['interest_rate'];
        $pMethod = $_POST['interest_method'];
        $pMinTerm = (float)$_POST['min_term'];
        $pMaxTerm = (float)$_POST['max_term'];
        $pTermType = $_POST['term_type'];
        $pFreq = $_POST['repayment_frequency'];
        $pPenalty = (float)$_POST['penalty_rate'];
        $pProcType = $_POST['processing_fee_type'];
        $pProcValue = (float)$_POST['processing_fee_value'];
        $pInsType = $_POST['insurance_fee_type'];
        $pInsValue = (float)$_POST['insurance_fee_value'];
        $pProductId = (int)$_POST['product_id'];
        $stmt->bind_param(
            'ssddsddsdsdsdsdi',
            $pName, $pDesc,
            $pMin, $pMax,
            $pRate, $pMethod,
            $pMinTerm, $pMaxTerm,
            $pTermType, $pFreq,
            $pPenalty,
            $pProcType, $pProcValue,
            $pInsType, $pInsValue,
            $pProductId
        );
        $stmt->execute();
        logAudit(currentUserId(), 'UPDATE_PRODUCT', 'loan_products', $pProductId);
        flash('success', 'Loan product updated.');
        redirect('loan-products.php');
    }

    if ($action === 'toggle') {
        $stmt = $conn->prepare("UPDATE loan_products SET is_active = 1 - is_active WHERE product_id = ?");
        $stmt->bind_param('i', $_POST['product_id']);
        $stmt->execute();
        redirect('loan-products.php');
    }
}

$products = $conn->query("SELECT * FROM loan_products ORDER BY product_id DESC")->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Loan Products</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Loan Products</li>
            </ol>
        </nav>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#productModal" onclick="openCreate()">
        <i class="fa-solid fa-plus me-1"></i>New Product
    </button>
</div>

<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr>
                <th>Product</th>
                <th>Range (<?php echo Helpers::e(SettingsService::currency()); ?>)</th>
                <th>Interest</th>
                <th>Method</th>
                <th>Term</th>
                <th>Fees</th>
                <th>Penalty %</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($products as $p): ?>
                <tr>
                    <td>
                        <div class="cell-main"><?php echo Helpers::e($p['product_name']); ?></div>
                        <div class="cell-sub"><?php echo Helpers::e($p['product_code']); ?></div>
                    </td>
                    <td><?php echo Helpers::money($p['min_amount']); ?> — <?php echo Helpers::money($p['max_amount']); ?></td>
                    <td><?php echo rtrim(rtrim(number_format($p['interest_rate'], 2), '0'), '.'); ?>%</td>
                    <td>
                        <span class="badge badge-<?php echo $p['interest_method'] === 'declining' ? 'blue' : ($p['interest_method'] === 'flat' ? 'teal' : 'amber'); ?>">
                            <?php echo Helpers::e(ucfirst($p['interest_method'])); ?>
                        </span>
                    </td>
                    <td class="cell-sub"><?php echo rtrim(rtrim(number_format($p['min_term'], 1), '0'), '.'); ?> — <?php echo rtrim(rtrim(number_format($p['max_term'], 1), '0'), '.'); ?> months</td>
                    <td class="cell-sub">
                        Proc <?php echo $p['processing_fee_type'] === 'percentage' ? $p['processing_fee_value'] . '%' : Helpers::money($p['processing_fee_value']); ?><br>
                        Ins <?php echo $p['insurance_fee_type'] === 'percentage' ? $p['insurance_fee_value'] . '%' : Helpers::money($p['insurance_fee_value']); ?>
                    </td>
                    <td><?php echo rtrim(rtrim(number_format($p['penalty_rate'], 2), '0'), '.'); ?>%</td>
                    <td><?php echo $p['is_active'] ? '<span class="badge badge-green">Active</span>' : '<span class="badge badge-gray">Inactive</span>'; ?></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-light border" onclick='openEdit(<?php echo json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)' title="Edit"><i class="fa-solid fa-pen"></i></button>
                            <form method="post" class="d-inline" data-confirm="Toggle product status?">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>">
                                <button type="submit" class="btn btn-light border" title="Toggle status"><i class="fa-solid fa-power-off"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$products): ?>
                <tr><td colspan="9" class="table-empty"><i class="fa-regular fa-folder-open mb-2 d-block" style="font-size:1.8rem;"></i>No products defined</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Product modal -->
<div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="post" id="productForm">
                <input type="hidden" name="action" id="productAction" value="create">
                <input type="hidden" name="product_id" id="productId">
                <div class="modal-header">
                    <h5 class="modal-title" id="productModalTitle">New Product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Product Name <span class="required-star">*</span></label>
                            <input type="text" class="form-control" name="product_name" id="p_name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Description</label>
                            <input type="text" class="form-control" name="description" id="p_desc">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Min Amount</label>
                            <input type="number" class="form-control" name="min_amount" id="p_min" step="0.01" min="0">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Max Amount</label>
                            <input type="number" class="form-control" name="max_amount" id="p_max" step="0.01" min="0">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Interest Rate %</label>
                            <input type="number" class="form-control" name="interest_rate" id="p_rate" step="0.01" min="0" value="0" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Interest Method</label>
                            <select class="form-select" name="interest_method" id="p_method">
                                <option value="declining">Declining Balance</option>
                                <option value="flat">Flat</option>
                                <option value="discount">Discount (upfront)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Min Term (months)</label>
                            <input type="number" class="form-control" name="min_term" id="p_min_term" step="0.1" min="1" value="1">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Max Term (months)</label>
                            <input type="number" class="form-control" name="max_term" id="p_max_term" step="0.1" min="1" value="12">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Term Type</label>
                            <select class="form-select" name="term_type" id="p_term_type">
                                <option value="monthly">Monthly</option>
                                <option value="annually">Annually</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Repayment Frequency</label>
                            <select class="form-select" name="repayment_frequency" id="p_freq">
                                <option value="monthly">Monthly</option>
                                <option value="weekly">Weekly</option>
                                <option value="biweekly">Bi-weekly</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Penalty Rate % p.a.</label>
                            <input type="number" class="form-control" name="penalty_rate" id="p_penalty" step="0.01" min="0" value="0">
                        </div>
                        <div class="col-12">
                            <div class="form-section-title" style="margin-top:4px;">Fees</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Processing Fee Type</label>
                            <select class="form-select" name="processing_fee_type" id="p_proc_type">
                                <option value="fixed">Fixed</option>
                                <option value="percentage">Percentage</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Processing Fee Value</label>
                            <input type="number" class="form-control" name="processing_fee_value" id="p_proc_val" step="0.01" min="0" value="0">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Insurance Fee Type</label>
                            <select class="form-select" name="insurance_fee_type" id="p_ins_type">
                                <option value="fixed">Fixed</option>
                                <option value="percentage">Percentage</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Insurance Fee Value</label>
                            <input type="number" class="form-control" name="insurance_fee_value" id="p_ins_val" step="0.01" min="0" value="0">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>Save Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openCreate() {
    document.getElementById('productForm').reset();
    document.getElementById('productAction').value = 'create';
    document.getElementById('productId').value = '';
    document.getElementById('productModalTitle').textContent = 'New Product';
}

function openEdit(p) {
    document.getElementById('productForm').reset();
    document.getElementById('productAction').value = 'update';
    document.getElementById('productId').value = p.product_id;
    document.getElementById('productModalTitle').textContent = 'Edit Product — ' + p.product_name;
    document.getElementById('p_name').value = p.product_name || '';
    document.getElementById('p_desc').value = p.description || '';
    document.getElementById('p_min').value = p.min_amount || 0;
    document.getElementById('p_max').value = p.max_amount || 0;
    document.getElementById('p_rate').value = p.interest_rate || 0;
    document.getElementById('p_method').value = p.interest_method || 'declining';
    document.getElementById('p_min_term').value = p.min_term || 1;
    document.getElementById('p_max_term').value = p.max_term || 12;
    document.getElementById('p_term_type').value = p.term_type || 'monthly';
    document.getElementById('p_freq').value = p.repayment_frequency || 'monthly';
    document.getElementById('p_penalty').value = p.penalty_rate || 0;
    document.getElementById('p_proc_type').value = p.processing_fee_type || 'fixed';
    document.getElementById('p_proc_val').value = p.processing_fee_value || 0;
    document.getElementById('p_ins_type').value = p.insurance_fee_type || 'fixed';
    document.getElementById('p_ins_val').value = p.insurance_fee_value || 0;
    new bootstrap.Modal(document.getElementById('productModal')).show();
}
</script>

<?php include 'includes/footer.php'; ?>