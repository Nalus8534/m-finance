<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole();

$uid = (int)($_SESSION['user_id'] ?? 0);

if (isset($_GET['all'])) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    flash('success', 'All notifications marked as read.');
    redirect('notifications.php');
}

$id = (int)($_GET['id'] ?? 0);
if ($id > 0) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?");
    $stmt->bind_param('ii', $id, $uid);
    $stmt->execute();
}

if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    echo json_encode(['ok' => true, 'unread_count' => NotificationService::unreadCount($uid)]);
} else {
    redirect('notifications.php');
}