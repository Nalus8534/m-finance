<?php
/**
 * AJAX — live loan calculator.
 * ?principal=&rate=&term=&method=&frequency=&start_date=&processing_fee=&processing_fee_type=&insurance_fee=&insurance_fee_type=
 *  → JSON { ok, html, summary }
 *
 * Rate is PER-PERIOD: it matches the selected repayment frequency (monthly/weekly/bi-weekly).
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../includes/calc-logic.php';
checkRole(['admin', 'loan_officer', 'manager', 'cashier']);

header('Content-Type: application/json');

$principal = (float)($_GET['principal'] ?? 0);
$rate      = (float)($_GET['rate'] ?? 0);
$term      = (int)($_GET['term'] ?? 0);
$method    = $_GET['method'] ?? 'declining';
$frequency = $_GET['frequency'] ?? 'monthly';
$startDate = trim($_GET['start_date'] ?? '') ?: date('Y-m-d');
$processingVal  = (float)($_GET['processing_fee'] ?? 0);
$processingType = in_array($_GET['processing_fee_type'] ?? '', ['fixed', 'percentage'], true) ? $_GET['processing_fee_type'] : 'percentage';
$insuranceVal   = (float)($_GET['insurance_fee'] ?? 0);
$insuranceType  = in_array($_GET['insurance_fee_type'] ?? '', ['fixed', 'percentage'], true) ? $_GET['insurance_fee_type'] : 'percentage';
if (!in_array($method, ['flat', 'declining', 'discount'], true)) $method = 'declining';
if (!in_array($frequency, ['monthly', 'weekly', 'biweekly'], true)) $frequency = 'monthly';

$result = computeLoanPreview($principal, $rate, $term, $method, $frequency, $startDate, $processingVal, $processingType, $insuranceVal, $insuranceType);

ob_start();
if ($result) {
    include __DIR__ . '/../includes/calculator-results.php';
    $html = ob_get_clean();
    echo json_encode(['ok' => true, 'html' => $html, 'summary' => $result['summary']]);
} else {
    ob_end_clean();
    echo json_encode(['ok' => true, 'html' => '', 'summary' => null]);
}