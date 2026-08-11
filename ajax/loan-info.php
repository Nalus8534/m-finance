<?php
/**
 * AJAX — loan info for the collection form.
 * ?loan_id=123  → JSON
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/bootstrap.php';
checkAuth();

header('Content-Type: application/json');
$loanId = (int)($_GET['loan_id'] ?? 0);
if ($loanId <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid loan.']);
    exit;
}

$stmt = $conn->prepare(
    "SELECT l.*, c.first_name AS c_first, c.last_name AS c_last, c.phone_number
     FROM loans l JOIN customers c ON c.customer_id = l.customer_id
     WHERE l.loan_id = ?"
);
$stmt->bind_param('i', $loanId);
$stmt->execute();
$loan = $stmt->get_result()->fetch_assoc();

if (!$loan) {
    echo json_encode(['ok' => false, 'error' => 'Loan not found.']);
    exit;
}

$schedule = LoanService::getSchedule($loanId);
$next = null;
foreach ($schedule as $r) {
    if ($r['status'] !== 'paid') { $next = $r; break; }
}

echo json_encode([
    'ok' => true,
    'loan' => [
        'id'          => (int)$loan['loan_id'],
        'code'        => $loan['loan_code'],
        'status'      => $loan['status'],
        'customer'    => trim(($loan['c_first']) . ' ' . ($loan['c_last'])),
        'phone'       => $loan['phone_number'],
        'principal'   => (float)$loan['principal_amount'],
        'total'       => (float)$loan['total_amount_payable'],
        'outstanding' => LoanService::outstanding($loanId),
        'is_defaulted'=> $loan['status'] === 'defaulted',
    ],
    'next_due' => $next ? [
        'amount'  => round((float)$next['total_due'] - (float)$next['total_paid'], 2),
        'date'    => $next['due_date'],
        'overdue' => (int)$next['days_overdue'],
    ] : null,
]);