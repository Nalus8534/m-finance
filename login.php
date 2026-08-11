<?php
require_once 'config.php';
require_once 'app/bootstrap.php';

if (isLoggedIn()) {
    redirect('index.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } else {
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid username or password.';
        } elseif ((int)$user['is_active'] !== 1) {
            $error = 'This account has been deactivated. Contact the administrator.';
        } else {
            $_SESSION['user_id']    = (int)$user['user_id'];
            $_SESSION['username']   = $user['username'];
            $_SESSION['role']       = $user['role'];
            $_SESSION['first_name'] = $user['first_name'];
            $_SESSION['last_name']  = $user['last_name'];

            $upd = $conn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
            $upd->bind_param('i', $user['user_id']);
            $upd->execute();

            logAudit($user['user_id'], 'LOGIN', 'users', $user['user_id']);
            flash('success', 'Welcome back, ' . $user['first_name'] . '!');
            redirect('index.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In · Microfinance System</title>
    <link rel="stylesheet" href="assets/libs/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/libs/fontawesome/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css">
    <style>
        body { background: linear-gradient(160deg, #F2F5F9 0%, #E8F4F2 100%); }
    </style>
</head>
<body>
<div class="login-body">
    <div class="login-panel">
        <div class="card p-4">
            <div class="text-center mb-4">
                <h4 class="mb-1 fw-bold">Microfinance System</h4>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2 px-3">
                    <i class="fa-solid fa-circle-exclamation me-2"></i><?php echo Helpers::e($error); ?>
                </div>
            <?php endif; ?>

            <form method="post" action="login.php" novalidate>
                <div class="mb-3">
                    <label class="form-label" for="username">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-solid fa-user"></i></span>
                        <input type="text" class="form-control" id="username" name="username"
                               placeholder="Enter your username" value="<?php echo Helpers::e($_POST['username'] ?? ''); ?>" required autofocus>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password"
                               placeholder="Enter your password" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="fa-solid fa-right-to-bracket me-2"></i>Sign In
                </button>
            </form>
        </div>
        <p class="text-center mt-3 mb-0" style="font-size:.75rem;color:var(--text-faint);">
            &copy; <?php echo date('Y'); ?> Microfinance System · Loan Management Suite
        </p>
    </div>
</div>
</body>
</html>