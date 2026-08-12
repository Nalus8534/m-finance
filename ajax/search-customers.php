<?php
/**
 * AJAX — live customer search.
 * ?q=John | ?q=20031225-16112-00001-25  → JSON { ok, html, count }
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager']);

header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) > 50) {
    echo json_encode(['ok' => false, 'error' => 'Query too long.']);
    exit;
}

$where = '';
if ($q !== '') {
    $qName = $conn->real_escape_string($q);
    $qDigits = $conn->real_escape_string(preg_replace('/\D/', '', $q));
    $where = "WHERE c.first_name LIKE '%$qName%'
        OR c.middle_name LIKE '%$qName%'
        OR c.last_name LIKE '%$qName%'";
    if ($qDigits !== '') {
        $where .= " OR REPLACE(c.id_number, '-', '') LIKE '%$qDigits%'
            OR REPLACE(c.phone_number, ' ', '') LIKE '%$qDigits%'
            OR REPLACE(c.alt_phone_number, ' ', '') LIKE '%$qDigits%'";
    }
}

$customers = $conn->query(
    "SELECT c.*,
        (SELECT COUNT(*) FROM loans l WHERE l.customer_id = c.customer_id) AS loan_count,
        (SELECT COUNT(*) FROM loan_applications a WHERE a.customer_id = c.customer_id) AS app_count
     FROM customers c $where ORDER BY c.customer_id DESC"
);

if (!$customers) {
    echo json_encode(['ok' => false, 'error' => $conn->error]);
    exit;
}

$rows = $customers->fetch_all(MYSQLI_ASSOC);
$searchQ = $q;

ob_start();
include __DIR__ . '/../includes/customer-rows.php';
$html = ob_get_clean();

echo json_encode(['ok' => true, 'html' => $html, 'count' => count($rows), 'q' => $q]);