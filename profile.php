<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole();

$page_title = 'My Profile';

$uid = (int)($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'profile') {
        $first = trim($_POST['first_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone_number'] ?? '');
        if ($first === '' || $last === '' || $email === '') {
            flash('error', 'First name, last name and email are required.');
        } else {
            $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, email = ?, phone_number = ? WHERE user_id = ?");
            $stmt->bind_param('ssssi', $first, $last, $email, $phone, $uid);
            $stmt->execute();
            $_SESSION['first_name'] = $first;
            $_SESSION['last_name'] = $last;
            logAudit($uid, 'PROFILE_UPDATE', 'users', $uid);
            flash('success', 'Profile updated.');
        }
    } elseif ($mode === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (strlen($new) < 6) {
            flash('error', 'New password must be at least 6 characters.');
        } elseif ($new !== $confirm) {
            flash('error', 'New passwords do not match.');
        } else {
            $row = $conn->query("SELECT password_hash FROM users WHERE user_id = $uid")->fetch_assoc();
            if (!password_verify($current, $row['password_hash'])) {
                flash('error', 'Current password is incorrect.');
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
                $stmt->bind_param('si', $hash, $uid);
                $stmt->execute();
                logAudit($uid, 'PASSWORD_CHANGE', 'users', $uid);
                flash('success', 'Password changed successfully.');
            }
        }
    }
    redirect('profile.php');
}

$u = $conn->query("SELECT * FROM users WHERE user_id = $uid")->fetch_assoc();
include 'includes/header.php';
?>

<div class="page-title-box mb-3">
    <h4 class="page-title mb-1">My Profile</h4>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
            <li class="breadcrumb-item active">My Profile</li>
        </ol>
    </nav>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card card-accent text-center">
            <div class="card-body">
                <div class="avatar avatar-lg mx-auto mb-3"><?php echo Helpers::initials($u['first_name'], $u['last_name']); ?></div>
                <h5 class="mb-1"><?php echo Helpers::e($u['first_name'] . ' ' . $u['last_name']); ?></h5>
                <p class="mb-1 badge <?php echo $u['role'] === 'admin' ? 'accent-soft' : 'badge-blue'; ?>"><?php echo Helpers::e(Helpers::roleLabel($u['role'])); ?></p>
                <p class="text-muted small mt-2 mb-0">@<?php echo Helpers::e($u['username']); ?></p>
                <hr>
                <div class="text-start small">
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Email</span><span><?php echo Helpers::e($u['email']); ?></span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Phone</span><span><?php echo Helpers::e($u['phone_number'] ?? '—'); ?></span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Last login</span><span><?php echo $u['last_login'] ? Helpers::dateFmt($u['last_login']) : 'Never'; ?></span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Member since</span><span><?php echo Helpers::dateFmt($u['created_at']); ?></span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-id-card me-2" style="color:var(--accent-600);"></i>Account Details</h6></div>
            <div class="card-body">
                <form method="post" action="profile.php" class="row g-3">
                    <input type="hidden" name="mode" value="profile">
                    <div class="col-md-6"><label class="form-label">First Name</label><input class="form-control" name="first_name" value="<?php echo Helpers::e($u['first_name']); ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Last Name</label><input class="form-control" name="last_name" value="<?php echo Helpers::e($u['last_name']); ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email" value="<?php echo Helpers::e($u['email']); ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone_number" value="<?php echo Helpers::e($u['phone_number'] ?? ''); ?>"></div>
                    <div class="col-12"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk me-1"></i>Save Profile</button></div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-lock me-2" style="color:var(--accent-600);"></i>Change Password</h6></div>
            <div class="card-body">
                <form method="post" action="profile.php" class="row g-3">
                    <input type="hidden" name="mode" value="password">
                    <div class="col-md-4"><label class="form-label">Current Password</label><input type="password" class="form-control" name="current_password" required autocomplete="current-password"></div>
                    <div class="col-md-4"><label class="form-label">New Password</label><input type="password" class="form-control" name="new_password" required autocomplete="new-password" minlength="6"></div>
                    <div class="col-md-4"><label class="form-label">Confirm New</label><input type="password" class="form-control" name="confirm_password" required autocomplete="new-password"></div>
                    <div class="col-12"><button class="btn btn-outline-primary" type="submit"><i class="fa-solid fa-key me-1"></i>Change Password</button></div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>