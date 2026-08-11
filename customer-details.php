<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager']);

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM customers WHERE customer_id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();

if (!$customer) {
    flash('error', 'Customer not found.');
    redirect('customers.php');
}

/* —— actions ——————————————————————————————————————————————————— */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_guarantor') {
        $stmt = $conn->prepare(
            "INSERT INTO guarantors (customer_id, guarantor_name, relationship, phone_number, id_number, residence_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $gName = $_POST['guarantor_name'];
        $gRelation = $_POST['relationship'] ?? '';
        $gPhone = $_POST['phone_number'] ?? '';
        $gId = $_POST['id_number'] ?? '';
        $gAddress = $_POST['residence_address'] ?? '';
        $stmt->bind_param('isssss', $id, $gName, $gRelation,
            $gPhone, $gId, $gAddress);
        $stmt->execute();
        logAudit(currentUserId(), 'ADD_GUARANTOR', 'guarantors', $conn->insert_id);
        flash('success', 'Guarantor added.');
        redirect('customer-details.php?id=' . $id);
    }

    if ($action === 'delete_guarantor') {
        $stmt = $conn->prepare("DELETE FROM guarantors WHERE guarantor_id = ? AND customer_id = ?");
        $stmt->bind_param('ii', $_POST['guarantor_id'], $id);
        $stmt->execute();
        flash('success', 'Guarantor removed.');
        redirect('customer-details.php?id=' . $id);
    }

    if ($action === 'add_reference') {
        $stmt = $conn->prepare(
            "INSERT INTO customer_references (customer_id, reference_name, relationship, phone_number, occupation, residence_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $rName = $_POST['reference_name'];
        $rRelation = $_POST['relationship'] ?? '';
        $rPhone = $_POST['phone_number'] ?? '';
        $rOccupation = $_POST['occupation'] ?? '';
        $rAddress = $_POST['residence_address'] ?? '';
        $stmt->bind_param('isssss', $id, $rName, $rRelation,
            $rPhone, $rOccupation, $rAddress);
        $stmt->execute();
        logAudit(currentUserId(), 'ADD_REFERENCE', 'customer_references', $conn->insert_id);
        flash('success', 'Reference added.');
        redirect('customer-details.php?id=' . $id);
    }

    if ($action === 'delete_reference') {
        $stmt = $conn->prepare("DELETE FROM customer_references WHERE reference_id = ? AND customer_id = ?");
        $stmt->bind_param('ii', $_POST['reference_id'], $id);
        $stmt->execute();
        flash('success', 'Reference removed.');
        redirect('customer-details.php?id=' . $id);
    }
}

$guarantors = $conn->query("SELECT * FROM guarantors WHERE customer_id = $id ORDER BY guarantor_id")->fetch_all(MYSQLI_ASSOC);
$references = $conn->query("SELECT * FROM customer_references WHERE customer_id = $id ORDER BY reference_id")->fetch_all(MYSQLI_ASSOC);
$loans = $conn->query(
    "SELECT l.*, p.product_name FROM loans l LEFT JOIN loan_products p ON p.product_id = l.product_id
     WHERE l.customer_id = $id ORDER BY l.loan_id DESC"
)->fetch_all(MYSQLI_ASSOC);
$applications = $conn->query(
    "SELECT a.*, p.product_name FROM loan_applications a LEFT JOIN loan_products p ON p.product_id = a.product_id
     WHERE a.customer_id = $id ORDER BY a.application_id DESC"
)->fetch_all(MYSQLI_ASSOC);

$page_title = $customer['first_name'] . ' ' . $customer['last_name'];
include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1"><?php echo Helpers::e($customer['first_name'] . ' ' . ($customer['middle_name'] ?? '') . ' ' . $customer['last_name']); ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="customers.php">Customers</a></li>
                <li class="breadcrumb-item active"><?php echo Helpers::e($customer['customer_code']); ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <a href="loan-applications.php?customer_id=<?php echo $id; ?>" class="btn btn-primary">
            <i class="fa-solid fa-file-circle-plus me-1"></i>New Loan Application
        </a>
        <a href="customer_analyses.php?customer_id=<?php echo $id; ?>" class="btn btn-outline-primary">
            <i class="fa-solid fa-magnifying-glass-chart me-1"></i>Analyze
        </a>
        <a href="customers.php" class="btn btn-light border"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
    </div>
</div>

<div class="row g-3">
    <!-- Profile -->
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="card-title"><i class="fa-solid fa-user me-2" style="color:var(--accent-600);"></i>Profile</h6>
                <span class="badge badge-teal"><?php echo Helpers::e($customer['customer_code']); ?></span>
            </div>
            <div class="card-body">
                <div class="kv"><span class="k">Gender</span><span class="v"><?php echo Helpers::e(ucfirst($customer['gender'] ?? '—')); ?></span></div>
                <div class="kv"><span class="k">Date of Birth</span><span class="v"><?php echo Helpers::dateFmt($customer['date_of_birth']); ?></span></div>
                <div class="kv"><span class="k">Marital Status</span><span class="v"><?php echo Helpers::e(ucfirst($customer['marital_status'] ?? '—')); ?></span></div>
                <div class="kv"><span class="k">ID Number</span><span class="v"><?php echo Helpers::e($customer['id_number']); ?> (<?php echo Helpers::e(str_replace('_', ' ', $customer['id_type'])); ?>)</span></div>
                <div class="kv"><span class="k">Family Members</span><span class="v"><?php echo (int)$customer['family_members']; ?></span></div>
                <div class="kv"><span class="k">Monthly Income</span><span class="v"><?php echo Helpers::e(SettingsService::currency()); ?> <?php echo Helpers::money($customer['monthly_income']); ?></span></div>
                <div class="kv"><span class="k">Registered</span><span class="v"><?php echo Helpers::dateTimeFmt($customer['created_at']); ?></span></div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h6 class="card-title"><i class="fa-solid fa-address-book me-2" style="color:var(--accent-600);"></i>Contact</h6>
            </div>
            <div class="card-body">
                <div class="kv"><span class="k">Phone</span><span class="v"><?php echo Helpers::e($customer['phone_number']); ?></span></div>
                <div class="kv"><span class="k">Alt. Phone</span><span class="v"><?php echo Helpers::e($customer['alt_phone_number'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Email</span><span class="v"><?php echo Helpers::e($customer['email'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Home Address</span><span class="v"><?php echo Helpers::e($customer['home_address'] ?: '—'); ?></span></div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h6 class="card-title"><i class="fa-solid fa-store me-2" style="color:var(--accent-600);"></i>Business</h6>
            </div>
            <div class="card-body">
                <div class="kv"><span class="k">Business Name</span><span class="v"><?php echo Helpers::e($customer['business_name'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Form</span><span class="v"><?php echo Helpers::e($customer['business_form'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Registration</span><span class="v"><?php echo Helpers::e($customer['business_registration_number'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Type</span><span class="v"><?php echo Helpers::e($customer['business_type'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Activity</span><span class="v"><?php echo Helpers::e($customer['business_activity'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Started</span><span class="v"><?php echo Helpers::dateFmt($customer['business_commencement_date']); ?></span></div>
                <div class="kv"><span class="k">Location</span><span class="v"><?php echo Helpers::e($customer['business_location'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Address</span><span class="v"><?php echo Helpers::e($customer['business_address'] ?: '—'); ?></span></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h6 class="card-title"><i class="fa-solid fa-briefcase me-2" style="color:var(--accent-600);"></i>Employment</h6>
            </div>
            <div class="card-body">
                <?php if ($customer['is_employed']): ?>
                    <div class="kv"><span class="k">Employer</span><span class="v"><?php echo Helpers::e($customer['employer_name'] ?: '—'); ?></span></div>
                    <div class="kv"><span class="k">Designation</span><span class="v"><?php echo Helpers::e($customer['designation'] ?: '—'); ?></span></div>
                <?php else: ?>
                    <p class="text-muted mb-0">Not employed</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <!-- Guarantors -->
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="card-title"><i class="fa-solid fa-handshake me-2" style="color:var(--accent-600);"></i>Guarantors</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#guarantorModal">
                    <i class="fa-solid fa-plus me-1"></i>Add Guarantor
                </button>
            </div>
            <div class="card-body">
                <?php if (!$guarantors): ?>
                    <p class="text-muted mb-0">No guarantors recorded.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Name</th><th>Relationship</th><th>Phone</th><th>ID</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($guarantors as $g): ?>
                                <tr>
                                    <td class="cell-main"><?php echo Helpers::e($g['guarantor_name']); ?></td>
                                    <td><?php echo Helpers::e($g['relationship'] ?: '—'); ?></td>
                                    <td><?php echo Helpers::e($g['phone_number'] ?: '—'); ?></td>
                                    <td class="cell-sub"><?php echo Helpers::e($g['id_number'] ?: '—'); ?></td>
                                    <td class="text-end">
                                        <form method="post" class="d-inline" data-confirm="Remove this guarantor?">
                                            <input type="hidden" name="action" value="delete_guarantor">
                                            <input type="hidden" name="guarantor_id" value="<?php echo (int)$g['guarantor_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- References -->
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="card-title"><i class="fa-solid fa-user-check me-2" style="color:var(--accent-600);"></i>References</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#referenceModal">
                    <i class="fa-solid fa-plus me-1"></i>Add Reference
                </button>
            </div>
            <div class="card-body">
                <?php if (!$references): ?>
                    <p class="text-muted mb-0">No references recorded.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Name</th><th>Relationship</th><th>Phone</th><th>Occupation</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($references as $r): ?>
                                <tr>
                                    <td class="cell-main"><?php echo Helpers::e($r['reference_name']); ?></td>
                                    <td><?php echo Helpers::e($r['relationship'] ?: '—'); ?></td>
                                    <td><?php echo Helpers::e($r['phone_number'] ?: '—'); ?></td>
                                    <td class="cell-sub"><?php echo Helpers::e($r['occupation'] ?: '—'); ?></td>
                                    <td class="text-end">
                                        <form method="post" class="d-inline" data-confirm="Remove this reference?">
                                            <input type="hidden" name="action" value="delete_reference">
                                            <input type="hidden" name="reference_id" value="<?php echo (int)$r['reference_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Loans -->
        <div class="card mb-3">
            <div class="card-header">
                <h6 class="card-title"><i class="fa-solid fa-hand-holding-dollar me-2" style="color:var(--accent-600);"></i>Loans (<?php echo count($loans); ?>)</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>Loan Code</th><th>Product</th><th>Principal</th><th>Status</th><th>Start</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($loans as $l): ?>
                            <tr>
                                <td class="cell-main"><?php echo Helpers::e($l['loan_code']); ?></td>
                                <td><?php echo Helpers::e($l['product_name'] ?: '—'); ?></td>
                                <td><?php echo Helpers::e(SettingsService::currency()); ?> <?php echo Helpers::money($l['principal_amount']); ?></td>
                                <td><?php echo Helpers::badge($l['status']); ?></td>
                                <td class="cell-sub"><?php echo Helpers::dateFmt($l['start_date']); ?></td>
                                <td class="text-end"><a href="loan-details.php?id=<?php echo (int)$l['loan_id']; ?>" class="btn btn-sm btn-light border"><i class="fa-solid fa-eye"></i></a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$loans): ?><tr><td colspan="6" class="table-empty">No loans yet</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Applications -->
        <div class="card">
            <div class="card-header">
                <h6 class="card-title"><i class="fa-solid fa-file-signature me-2" style="color:var(--accent-600);"></i>Loan Applications (<?php echo count($applications); ?>)</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>Application</th><th>Product</th><th>Amount</th><th>Status</th><th>Date</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($applications as $a): ?>
                            <tr>
                                <td class="cell-main"><?php echo Helpers::e($a['application_code']); ?></td>
                                <td><?php echo Helpers::e($a['product_name'] ?: '—'); ?></td>
                                <td><?php echo Helpers::e(SettingsService::currency()); ?> <?php echo Helpers::money($a['amount_requested']); ?></td>
                                <td><?php echo Helpers::badge($a['status']); ?></td>
                                <td class="cell-sub"><?php echo Helpers::dateFmt($a['application_date']); ?></td>
                                <td class="text-end">
                                    <a href="<?php echo $a['status'] === 'disbursed'
                                        ? 'loan-details.php?id=' . ($loans[array_search($a['application_id'], array_column($loans, 'application_id'))]['loan_id'] ?? 0)
                                        : 'loan-application-details.php?id=' . (int)$a['application_id']; ?>" class="btn btn-sm btn-light border"><i class="fa-solid fa-eye"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$applications): ?><tr><td colspan="6" class="table-empty">No applications yet</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Guarantor modal -->
<div class="modal fade" id="guarantorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <input type="hidden" name="action" value="add_guarantor">
                <div class="modal-header"><h5 class="modal-title">Add Guarantor</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="required-star">*</span></label>
                        <input type="text" class="form-control" name="guarantor_name" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Relationship</label>
                            <input type="text" class="form-control" name="relationship">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone_number">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">ID Number</label>
                            <input type="text" class="form-control" name="id_number">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Residence</label>
                            <input type="text" class="form-control" name="residence_address">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Guarantor</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reference modal -->
<div class="modal fade" id="referenceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <input type="hidden" name="action" value="add_reference">
                <div class="modal-header"><h5 class="modal-title">Add Reference</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="required-star">*</span></label>
                        <input type="text" class="form-control" name="reference_name" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Relationship</label>
                            <input type="text" class="form-control" name="relationship">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone_number">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Occupation</label>
                            <input type="text" class="form-control" name="occupation">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Residence</label>
                            <input type="text" class="form-control" name="residence_address">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Reference</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>