<?php
/**
 * MICROFINANCE SYSTEM — Core configuration & global helpers
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'u839560293_involve');

$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

/* ── Auth helpers ─────────────────────────────────────────────── */

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

function checkAuth(): void {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

function checkRole(array $allowed = ['admin', 'loan_officer', 'cashier', 'manager', 'hr']): void {
    checkAuth();
    if (!in_array($_SESSION['role'] ?? '', $allowed, true)) {
        flash('error', 'Access denied. Insufficient permissions.');
        header('Location: index.php');
        exit;
    }
}

function currentRole(): string {
    return $_SESSION['role'] ?? '';
}

function currentUserId(): int {
    return (int)($_SESSION['user_id'] ?? 0);
}

/* ── Flash messages ───────────────────────────────────────────── */

function flash(string $type, string $message): void {
    $_SESSION['flash'][$type] = $message;
}

function getFlash(): array {
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ── Input / output helpers ───────────────────────────────────── */

function sanitize($data): string {
    global $conn;
    return $conn->real_escape_string(trim((string)$data));
}

function getBaseUrl(): string {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return rtrim($protocol . '://' . $host . $dir, '/');
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

function tableExists(string $table): bool {
    global $conn;
    $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $res && $res->num_rows > 0;
}

/* ── Audit logging ────────────────────────────────────────────── */

function logAudit($userId, string $action, string $table, $recordId = null, $old = null, $new = null): void {
    global $conn;
    $stmt = $conn->prepare(
        "INSERT INTO audit_log (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) return;
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
    $oldJson = $old !== null ? json_encode($old) : null;
    $newJson = $new !== null ? json_encode($new) : null;
    $stmt->bind_param('issiisss', $userId, $action, $table, $recordId, $oldJson, $newJson, $ip, $ua);
    $stmt->execute();
}