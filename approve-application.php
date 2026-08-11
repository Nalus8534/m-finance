<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager', 'loan_officer']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('loan-applications.php');
}

$appId = (int)($_POST['application_id'] ?? 0);
$amountApproved = (float)($_POST['amount_approved'] ?? 0);
$rate = (float)($_POST['interest_rate'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM loan_applications WHERE application_id = ?");
$stmt->bind_param('i', $appId);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();

if (!$app) {
    flash('error', 'Application not found.');
    redirect('loan-applications.php');
}

if ($app['status'] !== 'analyzed') {
    flash('error', 'Only analyzed applications can be approved.');
    redirect('loan-application-details.php?id=' . $appId);
}

$stmt = $conn->prepare(
    "UPDATE loan_applications SET status = 'approved', amount_approved = ?, interest_rate = ?, approved_by = ?, approved_at = NOW()
     WHERE application_id = ?"
);
$approver = currentUserId();
$stmt->bind_param('ddii', $amountApproved, $rate, $approver, $appId);
$stmt->execute();

logAudit(currentUserId(), 'APPROVE_APPLICATION', 'loan_applications', $appId, ['status' => $app['status']], ['status' => 'approved', 'amount_approved' => $amountApproved]);

NotificationService::send((int)$app['loan_officer_id'], 'Application approved',
    'Application ' . $app['application_code'] . ' was approved for ' . number_format($amountApproved, 2) . '.',
    'loan-application-details.php?id=' . $appId);

flash('success', 'Application ' . $app['application_code'] . ' approved. It is now ready for disbursement.');
redirect('loan-application-details.php?id=' . $appId);