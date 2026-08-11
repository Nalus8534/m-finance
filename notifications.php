<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole();

$page_title = 'Notifications';

$uid = (int)($_SESSION['user_id'] ?? 0);
$filter = $_GET['filter'] ?? 'all';

$where = 'n.user_id = ' . $uid;
if ($filter === 'unread') {
    $where .= ' AND n.is_read = 0';
}

$notifications = $conn->query(
    "SELECT n.*, u.first_name, u.last_name
     FROM notifications n
     LEFT JOIN users u ON u.user_id = n.user_id
     WHERE $where ORDER BY n.notification_id DESC"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Notifications</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Notifications</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <div class="btn-group btn-group-sm" role="group">
            <a href="?filter=all" class="btn btn-<?php echo $filter === 'all' ? 'primary' : 'light border'; ?>">All</a>
            <a href="?filter=unread" class="btn btn-<?php echo $filter === 'unread' ? 'primary' : 'light border'; ?>">Unread</a>
        </div>
        <a href="mark-notification-read.php?all=1" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-check-double me-1"></i>Mark all read</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <?php if (!$notifications): ?>
            <div class="text-center py-5 text-muted">
                <i class="fa-regular fa-bell-slash mb-3 d-block" style="font-size:2.2rem; color:var(--text-faint);"></i>
                No notifications here<?php echo $filter === 'unread' ? ' — you are all caught up!' : '.'; ?>
            </div>
        <?php else: ?>
            <ul class="list-group list-group-flush" style="--bs-list-group-bg:transparent; border:none;">
                <?php foreach ($notifications as $n): ?>
                <li class="list-group-item notif-item px-2 py-3 <?php if ((int)$n['is_read'] === 0) echo 'notif-unread'; ?>" data-id="<?php echo (int)$n['notification_id']; ?>">
                    <div class="d-flex gap-3 align-items-start">
                        <div class="notif-dot <?php echo (int)$n['is_read'] === 0 ? 'notif-dot-unread' : ''; ?>"></div>
                        <div class="flex-grow-1">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
                                <strong><?php echo Helpers::e($n['title']); ?></strong>
                                <small class="text-muted"><?php echo Helpers::dateFmt($n['created_at']); ?></small>
                            </div>
                            <div class="text-muted small mt-1"><?php echo Helpers::e($n['message']); ?></div>
                            <?php if ($n['link']): ?>
                                <a href="<?php echo Helpers::e($n['link']); ?>" class="btn btn-sm btn-light border mt-2"><i class="fa-solid fa-arrow-right me-1"></i>View</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>