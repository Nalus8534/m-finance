<?php
/** @var string $page_title */
$page_title = $page_title ?? 'Microfinance System';
$f = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo Helpers::e($page_title); ?> · Microfinance System</title>
    <link rel="stylesheet" href="assets/libs/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/libs/datatables/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="assets/libs/fontawesome/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>

<aside id="sidebar">
    <?php include 'includes/sidebar.php'; ?>
</aside>

<div id="main">
    <header id="topbar">
        <div class="topbar-left">
            <button class="icon-btn d-lg-none" type="button" id="sidebarToggle" aria-label="Toggle navigation">
                <i class="fa-solid fa-bars"></i>
            </button>
            <span class="topbar-page-title d-none d-md-inline"><?php echo Helpers::e($page_title); ?></span>
        </div>
        <div class="ms-auto d-flex align-items-center gap-2">
            <?php
            $uid = (int)($_SESSION['user_id'] ?? 0);
            $unread = NotificationService::unreadCount($uid);
            ?>
            <a href="notifications.php" class="icon-btn" title="Notifications">
                <i class="fa-solid fa-bell"></i>
                <?php if ($unread > 0): ?>
                    <span class="notif-badge" id="notifBadge"><?php echo $unread; ?></span>
                <?php endif; ?>
            </a>
            <?php if (isset($_SESSION['first_name'])): ?>
            <div class="dropdown">
                <a href="#" class="user-chip dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="avatar"><?php echo Helpers::initials($_SESSION['first_name'] ?? '', $_SESSION['last_name'] ?? ''); ?></span>
                    <span class="d-none d-sm-block">
                        <strong class="d-block" style="font-size:.8rem; line-height:1.15;"><?php echo Helpers::e(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')); ?></strong>
                        <small class="d-block" style="font-size:.65rem; color:var(--text-faint); text-transform:uppercase; letter-spacing:.05em;"><?php echo Helpers::e(Helpers::roleLabel($_SESSION['role'] ?? '')); ?></small>
                    </span>
                    <i class="fa-solid fa-chevron-down caret"></i>
                </a>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="profile.php"><i class="fa-solid fa-user"></i>My Profile</a></li>
                    <li><a class="dropdown-item" href="notifications.php"><i class="fa-solid fa-bell"></i>Notifications</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="logout.php"><i class="fa-solid fa-arrow-right-from-bracket"></i>Sign Out</a></li>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </header>

    <div id="page">
        <?php foreach ($f as $type => $msg): ?>
            <div class="alert alert-<?php echo in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info'; ?> alert-auto alert-dismissible fade show mb-3">
                <i class="fa-solid fa-circle-info me-2"></i><?php echo Helpers::e($msg); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endforeach; ?>