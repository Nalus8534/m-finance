<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin']);

$page_title = 'User Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'create') {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $first = trim($_POST['first_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $phone = trim($_POST['phone_number'] ?? '');
        $role = $_POST['role'] ?? 'cashier';
        $password = $_POST['password'] ?? '';

        if ($username === '' || $email === '' || $first === '' || $last === '' || strlen($password) < 6) {
            flash('error', 'All fields are required (password min 6 characters).');
            redirect('users.php');
        }
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE username = ?");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            flash('error', "Username '$username' already exists.");
            redirect('users.php');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare(
            "INSERT INTO users (username, email, first_name, last_name, role, phone_number, password_hash, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
        );
        $stmt->bind_param('sssssss', $username, $email, $first, $last, $role, $phone, $hash);
        $stmt->execute();
        logAudit(currentUserId(), 'USER_CREATE', 'users', $conn->insert_id, null, json_encode(['username' => $username, 'role' => $role]));
        flash('success', "User '$username' created.");
    } elseif ($mode === 'update') {
        $id = (int)($_POST['user_id'] ?? 0);
        $email = trim($_POST['email'] ?? '');
        $first = trim($_POST['first_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $phone = trim($_POST['phone_number'] ?? '');
        $role = $_POST['role'] ?? 'cashier';
        if ($id && $first !== '' && $last !== '' && $email !== '') {
            $stmt = $conn->prepare(
                "UPDATE users SET email = ?, first_name = ?, last_name = ?, phone_number = ?, role = ? WHERE user_id = ?"
            );
            $stmt->bind_param('sssssi', $email, $first, $last, $phone, $role, $id);
            $stmt->execute();
            logAudit(currentUserId(), 'USER_UPDATE', 'users', $id);
            flash('success', 'User updated.');
        } else {
            flash('error', 'Missing fields.');
        }
    } elseif ($mode === 'toggle') {
        $id = (int)($_POST['user_id'] ?? 0);
        if ($id === currentUserId()) {
            flash('error', 'You cannot deactivate yourself.');
        } else {
            $stmt = $conn->prepare("UPDATE users SET is_active = 1 - is_active WHERE user_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            logAudit(currentUserId(), 'USER_TOGGLE', 'users', $id);
            flash('success', 'User status updated.');
        }
    } elseif ($mode === 'reset_password') {
        $id = (int)($_POST['user_id'] ?? 0);
        $password = $_POST['password'] ?? '';
        if ($id && strlen($password) >= 6) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
            $stmt->bind_param('si', $hash, $id);
            $stmt->execute();
            logAudit(currentUserId(), 'PASSWORD_RESET', 'users', $id);
            flash('success', 'Password reset.');
        } else {
            flash('error', 'Password must be at least 6 characters.');
        }
    }
    redirect('users.php');
}

$users = $conn->query("SELECT * FROM users ORDER BY user_id ASC")->fetch_all(MYSQLI_ASSOC);
include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">User Management</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Users</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createUserModal"><i class="fa-solid fa-plus me-1"></i>New User</button>
</div>

<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr>
                <th>User</th><th>Username</th><th>Email</th><th>Phone</th>
                <th>Role</th><th>Status</th><th>Last Login</th><th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td>
                        <div class="cell-main"><?php echo Helpers::e($u['first_name'] . ' ' . $u['last_name']); ?></div>
                        <?php if ((int)$u['user_id'] === (int)currentUserId()): ?><span class="badge accent-soft">You</span><?php endif; ?>
                    </td>
                    <td class="cell-main"><?php echo Helpers::e($u['username']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e($u['email']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e($u['phone_number'] ?? '—'); ?></td>
                    <td><span class="badge <?php echo $u['role'] === 'admin' ? 'accent-soft' : 'badge-blue'; ?>"><?php echo Helpers::e(Helpers::roleLabel($u['role'])); ?></span></td>
                    <td>
                        <?php if ((int)$u['is_active'] === 1): ?>
                            <span class="badge badge-green">Active</span>
                        <?php else: ?>
                            <span class="badge badge-red">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="cell-sub"><?php echo $u['last_login'] ? Helpers::dateFmt($u['last_login']) : 'Never'; ?></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm" role="group">
                            <button class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editUser<?php echo (int)$u['user_id']; ?>" title="Edit"><i class="fa-solid fa-pen"></i></button>
                            <button class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#resetPw<?php echo (int)$u['user_id']; ?>" title="Reset password"><i class="fa-solid fa-key"></i></button>
                            <form method="post" action="users.php" class="d-inline" data-confirm="Toggle active/inactive state for <?php echo Helpers::e($u['username']); ?>?">
                                <input type="hidden" name="mode" value="toggle">
                                <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
                                <button class="btn btn-<?php echo (int)$u['is_active'] === 1 ? 'danger-outline' : 'success'; ?> border" type="submit" title="<?php echo (int)$u['is_active'] === 1 ? 'Deactivate' : 'Activate'; ?>">
                                    <i class="fa-solid fa-<?php echo (int)$u['is_active'] === 1 ? 'user-slash' : 'user-check'; ?>"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>

                <?php foreach (['editUser', 'resetPw'] as $modalKind): ?>
                <div class="modal fade" id="<?php echo $modalKind; ?><?php echo (int)$u['user_id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                        <?php if ($modalKind === 'editUser'): ?>
                        <form method="post" action="users.php">
                            <input type="hidden" name="mode" value="update">
                            <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
                            <div class="modal-header"><h5 class="modal-title">Edit — <?php echo Helpers::e($u['username']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="row g-2">
                                    <div class="col-6"><label class="form-label">First Name</label><input class="form-control" name="first_name" value="<?php echo Helpers::e($u['first_name']); ?>" required></div>
                                    <div class="col-6"><label class="form-label">Last Name</label><input class="form-control" name="last_name" value="<?php echo Helpers::e($u['last_name']); ?>" required></div>
                                    <div class="col-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email" value="<?php echo Helpers::e($u['email']); ?>" required></div>
                                    <div class="col-6"><label class="form-label">Phone</label><input class="form-control" name="phone_number" value="<?php echo Helpers::e($u['phone_number'] ?? ''); ?>"></div>
                                    <div class="col-12"><label class="form-label">Role</label>
                                        <select class="form-select" name="role">
                                            <?php foreach (['admin', 'manager', 'loan_officer', 'cashier', 'hr'] as $r): ?>
                                                <option value="<?php echo $r; ?>" <?php echo $u['role'] === $r ? 'selected' : ''; ?>><?php echo Helpers::e(Helpers::roleLabel($r)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
                        </form>
                        <?php else: ?>
                        <form method="post" action="users.php">
                            <input type="hidden" name="mode" value="reset_password">
                            <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
                            <div class="modal-header"><h5 class="modal-title">Reset Password — <?php echo Helpers::e($u['username']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">New Password (min 6 chars)</label>
                                <input type="password" class="form-control" name="password" required autocomplete="new-password">
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-key me-1"></i>Reset</button></div>
                        </form>
                        <?php endif; ?>
                    </div></div>
                </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- create modal -->
<div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
        <form method="post" action="users.php">
            <input type="hidden" name="mode" value="create">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-user-plus me-2" style="color:var(--accent-600);"></i>New User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label">Username</label><input class="form-control" name="username" required></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email" required></div>
                    <div class="col-md-6"><label class="form-label">First Name</label><input class="form-control" name="first_name" required></div>
                    <div class="col-md-6"><label class="form-label">Last Name</label><input class="form-control" name="last_name" required></div>
                    <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone_number"></div>
                    <div class="col-md-6"><label class="form-label">Role</label>
                        <select class="form-select" name="role">
                            <?php foreach (['admin', 'manager', 'loan_officer', 'cashier', 'hr'] as $r): ?>
                                <option value="<?php echo $r; ?>"><?php echo Helpers::e(Helpers::roleLabel($r)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Password (min 6)</label><input type="password" class="form-control" name="password" required autocomplete="new-password"></div>
                    <div class="col-md-6 d-flex align-items-end"><button class="btn btn-primary w-100" type="submit"><i class="fa-solid fa-check me-1"></i>Create User</button></div>
                </div>
            </div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>