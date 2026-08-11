<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager', 'loan_officer']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('loan-applications.php');
}

$appId = (int)($_POST['application_id'] ?? 0);
$reason = trim((string)($_POST['reason'] ?? ''));

$stmt = $conn->prepare("SELECT * FROM loan_applications WHERE application_id = ?");
$stmt->bind_param('i', $appId);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();

if (!$app) {
    flash('error', 'Application not found.');
    redirect('loan-applications.php');
}

if (!in_array($app['status'], ['pending', 'analyzed'], true)) {
    flash('error', 'This application can no longer be rejected.');
    redirect('loan-application-details.php?id=' . $appId);
}

$stmt = $conn->prepare("UPDATE loan_applications SET status = 'rejected' WHERE application_id = ?");
$stmt->bind_param('i', $appId);
$stmt->execute();

logAudit(currentUserId(), 'REJECT_APPLICATION', 'loan_applications', $appId,
    ['status' => $app['status']], ['status' => 'rejected', 'reason' => $reason]);

NotificationService::send((int)$app['loan_officer_id'], 'Application rejected',
    'Application ' . $app['application_code'] . ' was rejected. Reason: ' . ($reason ?: 'not stated'),
    'loan-application-details.php?id=' . $appId);

flash('success', 'Application ' . $app['application_code'] . ' rejected.');
redirect('loan-application-details.php?id=' . $appId);