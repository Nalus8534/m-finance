<?php
/**
 * AJAX — customer picker for the loan application form.
 * ?q=name|code|phone  → JSON { ok, results: [{customer_id, name, customer_code, phone_number}] }
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager', 'cashier']);

header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) > 60) {
    echo json_encode(['ok' => false, 'error' => 'Query too long.']);
    exit;
}

if ($q === '') {
    echo json_encode(['ok' => true, 'results' => []]);
    exit;
}

$qName = $conn->real_escape_string($q);
$qDigits = $conn->real_escape_string(preg_replace('/\D/', '', $q));

$where = "(c.first_name LIKE '%$qName%' OR c.middle_name LIKE '%$qName%'
    OR c.last_name LIKE '%$qName%' OR c.customer_code LIKE '%$qName%'";
if ($qDigits !== '') {
    $where .= " OR REPLACE(c.phone_number, ' ', '') LIKE '%$qDigits%'";
}
$where .= ')';

$res = $conn->query(
    "SELECT c.customer_id, c.first_name, c.middle_name, c.last_name, c.customer_code, c.phone_number,
        (SELECT COUNT(*) FROM loans l WHERE l.customer_id = c.customer_id AND l.status = 'active') AS active_loans
     FROM customers c
     WHERE $where
     ORDER BY c.first_name, c.last_name
     LIMIT 10"
);

if (!$res) {
    echo json_encode(['ok' => false, 'error' => $conn->error]);
    exit;
}

$results = [];
foreach ($res as $c) {
    $results[] = [
        'customer_id'   => (int)$c['customer_id'],
        'name'          => trim(($c['first_name']) . ' ' . ($c['middle_name'] ?? '') . ' ' . ($c['last_name'])),
        'customer_code' => $c['customer_code'],
        'phone_number'  => $c['phone_number'],
        'active_loans'  => (int)($c['active_loans'] ?? 0),
    ];
}

echo json_encode(['ok' => true, 'results' => $results]);