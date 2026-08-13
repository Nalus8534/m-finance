<?php
/**
 * AJAX — live loan search.
 * ?q=&status=&product_id=  → JSON { ok, html, count }
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/bootstrap.php';
checkRole(['admin', 'cashier']);

header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) > 50) {
    echo json_encode(['ok' => false, 'error' => 'Query too long.']);
    exit;
}
$statusFilter = $_GET['status'] ?? '';
$productId = (int)($_GET['product_id'] ?? 0);

$where = 'WHERE 1';
if (in_array($statusFilter, ['active', 'completed', 'defaulted', 'written_off', 'pending', 'approved', 'disbursed'], true)) {
    $where .= " AND l.status = '" . $conn->real_escape_string($statusFilter) . "'";
}
if ($productId > 0) {
    $where .= " AND l.product_id = $productId";
}
if ($q !== '') {
    $qName = $conn->real_escape_string($q);
    $qDigits = $conn->real_escape_string(preg_replace('/\D/', '', $q));
    $where .= " AND (l.loan_code LIKE '%$qName%'";
    $where .= " OR c.first_name LIKE '%$qName%'";
    $where .= " OR c.middle_name LIKE '%$qName%'";
    $where .= " OR c.last_name LIKE '%$qName%'";
    $where .= " OR p.product_name LIKE '%$qName%'";
    if ($qDigits !== '') {
        $where .= " OR REPLACE(c.id_number, '-', '') LIKE '%$qDigits%'";
        $where .= " OR REPLACE(c.phone_number, ' ', '') LIKE '%$qDigits%'";
    }
    $where .= ')';
}

$sql = "SELECT l.*, c.first_name AS c_first, c.middle_name AS c_middle, c.last_name AS c_last,
            c.phone_number, p.product_name
        FROM loans l
        JOIN customers c ON c.customer_id = l.customer_id
        LEFT JOIN loan_products p ON p.product_id = l.product_id
        $where
        ORDER BY l.loan_id DESC";

$res = $conn->query($sql);
if (!$res) {
    echo json_encode(['ok' => false, 'error' => $conn->error]);
    exit;
}

$loans = $res->fetch_all(MYSQLI_ASSOC);

ob_start();
include __DIR__ . '/../includes/loan-rows.php';
$html = ob_get_clean();

echo json_encode(['ok' => true, 'html' => $html, 'count' => count($loans), 'q' => $q]);