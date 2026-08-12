<?php
/**
 * AJAX — live loan application search.
 * ?q=...&status=...  → JSON { ok, html, count }
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager', 'cashier']);

header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) > 50) {
    echo json_encode(['ok' => false, 'error' => 'Query too long.']);
    exit;
}
$statusFilter = $_GET['status'] ?? '';

$where = 'WHERE 1';
if (in_array($statusFilter, ['pending', 'analyzed', 'approved', 'rejected', 'disbursed'], true)) {
    $where .= " AND a.status = '" . $conn->real_escape_string($statusFilter) . "'";
}

if ($q !== '') {
    $qName = $conn->real_escape_string($q);
    $qDigits = $conn->real_escape_string(preg_replace('/\D/', '', $q));
    $where .= " AND (a.application_code LIKE '%$qName%'";
    $where .= " OR c.first_name LIKE '%$qName%'";
    $where .= " OR c.middle_name LIKE '%$qName%'";
    $where .= " OR c.last_name LIKE '%$qName%'";
    if ($qDigits !== '') {
        $where .= " OR REPLACE(c.id_number, '-', '') LIKE '%$qDigits%'";
        $where .= " OR REPLACE(c.phone_number, ' ', '') LIKE '%$qDigits%'";
        $where .= " OR REPLACE(c.alt_phone_number, ' ', '') LIKE '%$qDigits%'";
    }
    $where .= ')';
}

$sql = "SELECT a.*, c.first_name AS c_first, c.middle_name AS c_middle, c.last_name AS c_last,
            c.phone_number AS c_phone,
            p.product_name, u.first_name AS o_first, u.last_name AS o_last
        FROM loan_applications a
        JOIN customers c ON c.customer_id = a.customer_id
        JOIN loan_products p ON p.product_id = a.product_id
        LEFT JOIN users u ON u.user_id = a.loan_officer_id
        $where
        ORDER BY a.application_id DESC";

$res = $conn->query($sql);
if (!$res) {
    echo json_encode(['ok' => false, 'error' => $conn->error]);
    exit;
}

$applications = $res->fetch_all(MYSQLI_ASSOC);
$searchQ = $q;

ob_start();
include __DIR__ . '/../includes/application-rows.php';
$html = ob_get_clean();

echo json_encode(['ok' => true, 'html' => $html, 'count' => count($applications), 'q' => $q, 'status' => $statusFilter]);