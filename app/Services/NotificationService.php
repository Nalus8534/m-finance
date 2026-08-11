<?php
namespace App\Services;

/**
 * MICROFINANCE SYSTEM — In-app notifications + delivery log
 */
class NotificationService
{
    public static function send(int $userId, string $title, string $message, ?string $link = null): bool
    {
        global $conn;
        $stmt = $conn->prepare(
            "INSERT INTO notifications (user_id, title, message, link) VALUES (?, ?, ?, ?)"
        );
        if (!$stmt) return false;
        $stmt->bind_param('isss', $userId, $title, $message, $link);
        return $stmt->execute();
    }

    /**
     * Log an outbound notification attempt (SMS/email/pusher).
     */
    public static function log(string $channel, string $recipient, ?string $subject, ?string $body, string $status = 'sent', ?string $details = null): bool
    {
        global $conn;
        $stmt = $conn->prepare(
            "INSERT INTO notification_log (channel, recipient, subject, body, status, details)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) return false;
        $stmt->bind_param('ssssss', $channel, $recipient, $subject, $body, $status, $details);
        return $stmt->execute();
    }

    public static function unreadCount(int $userId): int
    {
        global $conn;
        $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (int)($row['c'] ?? 0);
    }

    public static function recent(int $userId, int $limit = 8): array
    {
        global $conn;
        $stmt = $conn->prepare(
            "SELECT * FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT " . (int)$limit
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public static function markRead(int $notificationId, int $userId): bool
    {
        global $conn;
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?");
        $stmt->bind_param('ii', $notificationId, $userId);
        return $stmt->execute();
    }

    public static function markAllRead(int $userId): bool
    {
        global $conn;
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        $stmt->bind_param('i', $userId);
        return $stmt->execute();
    }
}