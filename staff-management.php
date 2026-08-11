<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'hr']);

$page_title = 'Staff Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'create') {
        $first = trim($_POST['first_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $idNumber = trim($_POST['id_number'] ?? '');
        $phone = trim($_POST['phone_number'] ?? '');
        if ($first === '' || $last === '' || $idNumber === '' || $phone === '') {
            flash('error', 'Names, ID number and phone are required.');
        } else {
            $next = (int)$conn->query("SELECT COALESCE(MAX(CAST(SUBSTRING(staff_code, 3) AS UNSIGNED)), 0) + 1 FROM staff")->fetch_row()[0];
            $code = 'ST' . str_pad($next, 4, '0', STR_PAD_LEFT);
            $stmt = $conn->prepare(
                "INSERT INTO staff (staff_code, user_id, first_name, last_name, id_number, id_type, date_of_birth, gender, marital_status,
                    phone_number, email, address, position, department, employment_type, employment_date, salary, bank_name, bank_account,
                    emergency_contact_name, emergency_contact_phone, emergency_contact_relationship, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)"
            );
            $userId = !empty($_POST['user_id']) ? (int)$_POST['user_id'] : null;
            if ($userId === 0) $userId = null;
            $sIdType = $_POST['id_type'] ?? 'national_id';
            $sDob = ($_POST['date_of_birth'] ?? '') ?: null;
            $sGender = ($_POST['gender'] ?? '') ?: null;
            $sMarital = ($_POST['marital_status'] ?? '') ?: null;
            $sEmail = ($_POST['email'] ?? '') ?: null;
            $sAddress = ($_POST['address'] ?? '') ?: null;
            $sPosition = $_POST['position'] ?? 'field_agent';
            $sDepartment = $_POST['department'] ?? 'operations';
            $sEmpType = $_POST['employment_type'] ?? 'full_time';
            $sEmpDate = $_POST['employment_date'] ?? date('Y-m-d');
            $sSalary = (float)($_POST['salary'] ?? 0);
            $sBankName = ($_POST['bank_name'] ?? '') ?: null;
            $sBankAcct = ($_POST['bank_account'] ?? '') ?: null;
            $sEmergName = ($_POST['emergency_contact_name'] ?? '') ?: null;
            $sEmergPhone = ($_POST['emergency_contact_phone'] ?? '') ?: null;
            $sEmergRelation = ($_POST['emergency_contact_relationship'] ?? '') ?: null;
            $sCreatedBy = currentUserId();
            $stmt->bind_param('sisssssssssssssssdssssi',
                $code, $userId, $first, $last, $idNumber,
                $sIdType,
                $sDob,
                $sGender,
                $sMarital,
                $phone, $sEmail, $sAddress,
                $sPosition,
                $sDepartment,
                $sEmpType,
                $sEmpDate,
                $sSalary,
                $sBankName, $sBankAcct,
                $sEmergName,
                $sEmergPhone,
                $sEmergRelation,
                $sCreatedBy);
            $stmt->execute();
            logAudit(currentUserId(), 'STAFF_CREATE', 'staff', $conn->insert_id, null, json_encode(['code' => $code]));
            flash('success', "Staff member '$first $last' added ($code).");
        }
    } elseif ($mode === 'update') {
        $id = (int)$_POST['staff_id'];
        $stmt = $conn->prepare(
            "UPDATE staff SET user_id = ?, first_name = ?, last_name = ?, phone_number = ?, email = ?, address = ?,
                position = ?, department = ?, employment_type = ?, employment_date = ?, salary = ?, bank_name = ?, bank_account = ?,
                emergency_contact_name = ?, emergency_contact_phone = ?, emergency_contact_relationship = ?
             WHERE staff_id = ?"
        );
        $userId = !empty($_POST['user_id']) ? (int)$_POST['user_id'] : null;
        if ($userId === 0) $userId = null;
        $uFirst = trim($_POST['first_name'] ?? '');
        $uLast = trim($_POST['last_name'] ?? '');
        $uPhone = trim($_POST['phone_number'] ?? '');
        $uEmail = ($_POST['email'] ?? '') ?: null;
        $uAddress = ($_POST['address'] ?? '') ?: null;
        $uPosition = $_POST['position'] ?? 'field_agent';
        $uDepartment = $_POST['department'] ?? 'operations';
        $uEmpType = $_POST['employment_type'] ?? 'full_time';
        $uEmpDate = $_POST['employment_date'] ?? date('Y-m-d');
        $uSalary = (float)($_POST['salary'] ?? 0);
        $uBankName = ($_POST['bank_name'] ?? '') ?: null;
        $uBankAcct = ($_POST['bank_account'] ?? '') ?: null;
        $uEmergName = ($_POST['emergency_contact_name'] ?? '') ?: null;
        $uEmergPhone = ($_POST['emergency_contact_phone'] ?? '') ?: null;
        $uEmergRelation = ($_POST['emergency_contact_relationship'] ?? '') ?: null;
        $stmt->bind_param('isssssssssdsssssi',
            $userId,
            $uFirst, $uLast,
            $uPhone, $uEmail, $uAddress,
            $uPosition, $uDepartment,
            $uEmpType,
            $uEmpDate,
            $uSalary,
            $uBankName, $uBankAcct,
            $uEmergName,
            $uEmergPhone,
            $uEmergRelation,
            $id);
        $stmt->execute();
        logAudit(currentUserId(), 'STAFF_UPDATE', 'staff', $id);
        flash('success', 'Staff record updated.');
    } elseif ($mode === 'status') {
        $id = (int)$_POST['staff_id'];
        $status = $_POST['status'] ?? 'active';
        $stmt = $conn->prepare("UPDATE staff SET status = ? WHERE staff_id = ?");
        $stmt->bind_param('si', $status, $id);
        $stmt->execute();
        logAudit(currentUserId(), 'STAFF_STATUS', 'staff', $id);
        flash('success', 'Staff status updated.');
    }
    redirect('staff-management.php');
}

$staff = $conn->query(
    "SELECT s.*, u.username,
            (SELECT COUNT(*) FROM attendance a WHERE a.staff_id = s.staff_id) AS attendance_days
     FROM staff s LEFT JOIN users u ON u.user_id = s.user_id
     ORDER BY s.staff_code"
)->fetch_all(MYSQLI_ASSOC);

$userOptions = $conn->query("SELECT user_id, username, first_name, last_name, is_active FROM users ORDER BY username")->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Staff Management</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Staff</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal"><i class="fa-solid fa-plus me-1"></i>Add Staff</button>
</div>

<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr><th>Staff</th><th>Code</th><th>Position</th><th>Department</th><th>Phone</th><th>User Account</th><th class="text-end">Salary</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($staff as $s): ?>
                <tr>
                    <td>
                        <div class="cell-main"><?php echo Helpers::e($s['first_name'] . ' ' . $s['last_name']); ?></div>
                        <div class="cell-sub"><?php echo Helpers::e($s['email'] ?? '—'); ?></div>
                    </td>
                    <td class="cell-main"><?php echo Helpers::e($s['staff_code']); ?></td>
                    <td><span class="badge badge-blue"><?php echo Helpers::e(ucfirst(str_replace('_', ' ', $s['position']))); ?></span></td>
                    <td class="cell-sub"><?php echo Helpers::e(ucfirst(str_replace('_', ' ', $s['department']))); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e($s['phone_number']); ?></td>
                    <td class="cell-sub"><?php echo $s['username'] ? Helpers::e($s['username']) : '<span class="text-muted">—</span>'; ?></td>
                    <td class="text-end fw-semibold"><?php echo Helpers::money($s['salary']); ?></td>
                    <td><span class="badge <?php echo match ($s['status']) { 'active' => 'badge-green', 'suspended' => 'badge-amber', 'terminated' => 'badge-red', default => 'badge-grey' }; ?>"><?php echo Helpers::e(ucfirst($s['status'])); ?></span></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm" role="group">
                            <button class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editModal<?php echo (int)$s['staff_id']; ?>"><i class="fa-solid fa-pen"></i></button>
                            <form method="post" action="staff-management.php" class="d-inline" data-confirm="Change status of <?php echo Helpers::e($s['first_name'] . ' ' . $s['last_name']); ?>?">
                                <input type="hidden" name="mode" value="status">
                                <input type="hidden" name="staff_id" value="<?php echo (int)$s['staff_id']; ?>">
                                <select class="form-select form-select-sm" name="status" onchange="this.form.submit()" style="width:auto;border-radius:.5rem 0 0 .5rem;">
                                    <?php foreach (['active', 'inactive', 'suspended', 'terminated'] as $st): ?>
                                        <option value="<?php echo $st; ?>" <?php echo $s['status'] === $st ? 'selected' : ''; ?>><?php echo ucfirst($st); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                    </td>
                </tr>

                <div class="modal fade" id="editModal<?php echo (int)$s['staff_id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
                        <form method="post" action="staff-management.php">
                            <input type="hidden" name="mode" value="update">
                            <input type="hidden" name="staff_id" value="<?php echo (int)$s['staff_id']; ?>">
                            <div class="modal-header"><h5 class="modal-title">Edit — <?php echo Helpers::e($s['first_name'] . ' ' . $s['last_name']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="row g-3">
                                    <div class="col-md-6"><label class="form-label">First Name</label><input class="form-control" name="first_name" value="<?php echo Helpers::e($s['first_name']); ?>" required></div>
                                    <div class="col-md-6"><label class="form-label">Last Name</label><input class="form-control" name="last_name" value="<?php echo Helpers::e($s['last_name']); ?>" required></div>
                                    <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone_number" value="<?php echo Helpers::e($s['phone_number']); ?>" required></div>
                                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email" value="<?php echo Helpers::e($s['email'] ?? ''); ?>"></div>
                                    <div class="col-md-4"><label class="form-label">Position</label>
                                        <select class="form-select" name="position">
                                            <?php foreach (['loan_officer', 'cashier', 'manager', 'hr', 'admin', 'field_agent'] as $p): ?>
                                                <option value="<?php echo $p; ?>" <?php echo $s['position'] === $p ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $p)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4"><label class="form-label">Department</label>
                                        <select class="form-select" name="department">
                                            <?php foreach (['operations', 'finance', 'hr', 'management', 'field_operations'] as $d): ?>
                                                <option value="<?php echo $d; ?>" <?php echo $s['department'] === $d ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $d)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4"><label class="form-label">Employment Type</label>
                                        <select class="form-select" name="employment_type">
                                            <?php foreach (['full_time', 'part_time', 'contract', 'intern'] as $et): ?>
                                                <option value="<?php echo $et; ?>" <?php echo $s['employment_type'] === $et ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $et)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4"><label class="form-label">Employment Date</label><input type="date" class="form-control" name="employment_date" value="<?php echo $s['employment_date']; ?>"></div>
                                    <div class="col-md-4"><label class="form-label">Monthly Salary (<?php echo Helpers::e(SettingsService::currency()); ?>)</label><input type="number" step="0.01" min="0" class="form-control" name="salary" value="<?php echo $s['salary']; ?>"></div>
                                    <div class="col-md-4"><label class="form-label">User Account</label>
                                        <select class="form-select" name="user_id">
                                            <option value="">None</option>
                                            <?php foreach ($userOptions as $u): ?>
                                                <option value="<?php echo (int)$u['user_id']; ?>" <?php echo $s['user_id'] == $u['user_id'] ? 'selected' : ''; ?>><?php echo Helpers::e($u['username']); ?> (<?php echo Helpers::e($u['first_name']); ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6"><label class="form-label">Bank Name</label><input class="form-control" name="bank_name" value="<?php echo Helpers::e($s['bank_name'] ?? ''); ?>"></div>
                                    <div class="col-md-6"><label class="form-label">Bank Account</label><input class="form-control" name="bank_account" value="<?php echo Helpers::e($s['bank_account'] ?? ''); ?>"></div>
                                    <div class="col-md-6"><label class="form-label">Emergency Contact</label><input class="form-control" name="emergency_contact_name" value="<?php echo Helpers::e($s['emergency_contact_name'] ?? ''); ?>"></div>
                                    <div class="col-md-3"><label class="form-label">Their Phone</label><input class="form-control" name="emergency_contact_phone" value="<?php echo Helpers::e($s['emergency_contact_phone'] ?? ''); ?>"></div>
                                    <div class="col-md-3"><label class="form-label">Relationship</label><input class="form-control" name="emergency_contact_relationship" value="<?php echo Helpers::e($s['emergency_contact_relationship'] ?? ''); ?>"></div>
                                    <div class="col-12"><label class="form-label">Address</label><textarea class="form-control" name="address" rows="2"><?php echo Helpers::e($s['address'] ?? ''); ?></textarea></div>
                                </div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
                        </form>
                    </div></div>
                </div>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <form method="post" action="staff-management.php">
            <input type="hidden" name="mode" value="create">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-id-badge me-2" style="color:var(--accent-600);"></i>Add Staff Member</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">First Name</label><input class="form-control" name="first_name" required></div>
                    <div class="col-md-6"><label class="form-label">Last Name</label><input class="form-control" name="last_name" required></div>
                    <div class="col-md-6"><label class="form-label">ID Number</label><input class="form-control" name="id_number" required></div>
                    <div class="col-md-6"><label class="form-label">ID Type</label>
                        <select class="form-select" name="id_type"><option value="national_id">National ID</option><option value="passport">Passport</option><option value="driving_license">Driving License</option></select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone_number" required></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email"></div>
                    <div class="col-md-4"><label class="form-label">Date of Birth</label><input type="date" class="form-control" name="date_of_birth"></div>
                    <div class="col-md-4"><label class="form-label">Gender</label>
                        <select class="form-select" name="gender"><option value="">—</option><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select>
                    </div>
                    <div class="col-md-4"><label class="form-label">Marital Status</label>
                        <select class="form-select" name="marital_status"><option value="">—</option><option value="single">Single</option><option value="married">Married</option><option value="divorced">Divorced</option><option value="widowed">Widowed</option></select>
                    </div>
                    <div class="col-md-4"><label class="form-label">Position</label>
                        <select class="form-select" name="position">
                            <?php foreach (['loan_officer', 'cashier', 'manager', 'hr', 'admin', 'field_agent'] as $p): ?><option value="<?php echo $p; ?>"><?php echo ucfirst(str_replace('_', ' ', $p)); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label">Department</label>
                        <select class="form-select" name="department">
                            <?php foreach (['operations', 'finance', 'hr', 'management', 'field_operations'] as $d): ?><option value="<?php echo $d; ?>"><?php echo ucfirst(str_replace('_', ' ', $d)); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label">Employment Type</label>
                        <select class="form-select" name="employment_type">
                            <?php foreach (['full_time', 'part_time', 'contract', 'intern'] as $et): ?><option value="<?php echo $et; ?>"><?php echo ucfirst(str_replace('_', ' ', $et)); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Employment Date</label><input type="date" class="form-control" name="employment_date" value="<?php echo date('Y-m-d'); ?>"></div>
                    <div class="col-md-6"><label class="form-label">Monthly Salary (<?php echo Helpers::e(SettingsService::currency()); ?>)</label><input type="number" step="0.01" min="0" class="form-control" name="salary" value="0"></div>
                    <div class="col-md-6"><label class="form-label">Bank Name</label><input class="form-control" name="bank_name"></div>
                    <div class="col-md-6"><label class="form-label">Bank Account</label><input class="form-control" name="bank_account"></div>
                    <div class="col-md-6"><label class="form-label">Emergency Contact</label><input class="form-control" name="emergency_contact_name"></div>
                    <div class="col-md-3"><label class="form-label">Their Phone</label><input class="form-control" name="emergency_contact_phone"></div>
                    <div class="col-md-3"><label class="form-label">Relationship</label><input class="form-control" name="emergency_contact_relationship"></div>
                    <div class="col-12"><label class="form-label">Address</label><textarea class="form-control" name="address" rows="2"></textarea></div>
                    <div class="col-12"><label class="form-label">Link to User Account</label>
                        <select class="form-select" name="user_id">
                            <option value="">None</option>
                            <?php foreach ($userOptions as $u): ?><option value="<?php echo (int)$u['user_id']; ?>"><?php echo Helpers::e($u['username']); ?> (<?php echo Helpers::e($u['first_name']); ?>)</option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1"></i>Add Staff</button></div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>