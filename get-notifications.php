<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole();

header('Content-Type: application/json');

$uid = (int)($_SESSION['user_id'] ?? 0);
$limit = min(50, max(1, (int)($_GET['limit'] ?? 10)));

$stmt = $conn->prepare(
    "SELECT notification_id, title, message, link, is_read, created_at
     FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT ?"
);
$stmt->bind_param('ii', $uid, $limit);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

echo json_encode([
    'unread_count' => NotificationService::unreadCount($uid),
    'items'        => $items,
]);