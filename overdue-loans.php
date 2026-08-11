<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager', 'loan_officer']);

$page_title = 'Overdue Loans';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'log_arrears') {
    $stmt = $conn->prepare(
        "INSERT INTO arrears_management (loan_id, customer_id, overdue_amount, days_overdue, action_taken,
            action_details, action_by, action_date, follow_up_date)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $oLoanId = (int)$_POST['loan_id'];
        $oCustomerId = (int)$_POST['customer_id'];
        $oAmount = (float)$_POST['overdue_amount'];
        $oDays = (int)$_POST['days_overdue'];
        $oAction = $_POST['action_taken'];
        $oDetails = $_POST['action_details'] ?? '';
        $oDate = date('Y-m-d');
        $oFollowUp = $_POST['follow_up_date'] ?: null;
        $oActionBy = currentUserId();
        $stmt->bind_param('iidississ',
            $oLoanId, $oCustomerId, $oAmount,
            $oDays, $oAction, $oDetails,
            $oActionBy, $oDate, $oFollowUp);
        $stmt->execute();
        logAudit(currentUserId(), 'LOG_ARREARS_ACTION', 'arrears_management', $conn->insert_id);
        NotificationService::log('sms', 'overdue-' . $oLoanId, 'Overdue follow-up',
            $oDetails, 'pending');
    flash('success', 'Arrears action recorded.');
    redirect('overdue-loans.php');
}

/* loans with overdue schedule rows, with oldest-due day counts */
$rows = $conn->query(
    "SELECT l.loan_id, l.loan_code, l.total_amount_payable,
            c.customer_id, c.first_name AS c_first, c.last_name AS c_last, c.phone_number,
            SUM(rs.total_due - rs.total_paid) AS overdue_amount,
            MAX(rs.days_overdue) AS days_overdue,
            MIN(rs.due_date) AS oldest_due
     FROM repayment_schedule rs
     JOIN loans l ON l.loan_id = rs.loan_id
     JOIN customers c ON c.customer_id = l.customer_id
     WHERE rs.status = 'overdue'
     GROUP BY l.loan_id, l.loan_code, l.total_amount_payable, c.customer_id, c.first_name, c.last_name, c.phone_number
     ORDER BY days_overdue DESC, oldest_due ASC"
)->fetch_all(MYSQLI_ASSOC);

$settings = SettingsService::penalty();
include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Overdue Loans</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Overdue Loans</li>
            </ol>
        </nav>
    </div>
    <a href="penalty-configuration.php" class="btn btn-outline-primary"><i class="fa-solid fa-sliders me-1"></i>Penalty Settings</a>
</div>

<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr>
                <th>Loan</th><th>Customer</th><th>Days Overdue</th><th>Oldest Due</th>
                <th class="text-end">Overdue Amount</th><th class="text-end">Est. Penalty</th><th>Status</th><th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
                $estPenalty = 0.0;
                $overdue = (float)$r['overdue_amount'];
                $days = max(0, (int)$r['days_overdue'] - $settings['grace']);
                if ($settings['enabled'] && $days > 0) {
                    $estPenalty = $overdue * (($settings['rate'] > 0 ? $settings['rate'] : 5) / 100 / 365) * $days;
                    if ($settings['min_amount'] > 0 && $estPenalty > 0 && $estPenalty < $settings['min_amount']) $estPenalty = $settings['min_amount'];
                    if ($settings['max_amount'] > 0 && $estPenalty > $settings['max_amount']) $estPenalty = $settings['max_amount'];
                    $estPenalty = round($estPenalty, 2);
                }
                ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($r['loan_code']); ?></td>
                    <td>
                        <div class="cell-main"><?php echo Helpers::e($r['c_first'] . ' ' . $r['c_last']); ?></div>
                        <div class="cell-sub"><?php echo Helpers::e($r['phone_number']); ?></div>
                    </td>
                    <td><span class="badge badge-<?php echo $days >= 30 ? 'red' : 'amber'; ?>"><?php echo $days; ?> days</span></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($r['oldest_due']); ?></td>
                    <td class="text-end fw-semibold text-danger"><?php echo Helpers::money($overdue); ?></td>
                    <td class="text-end"><?php echo Helpers::money($estPenalty); ?></td>
                    <td><span class="badge badge-red">Overdue</span></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#arrearsModal<?php echo (int)$r['loan_id']; ?>" title="Log follow-up">
                                <i class="fa-solid fa-phone-volume"></i>
                            </button>
                            <a href="collections.php?loan_id=<?php echo (int)$r['loan_id']; ?>" class="btn btn-primary" title="Collect"><i class="fa-solid fa-money-bill-transfer"></i></a>
                            <a href="loan-details.php?id=<?php echo (int)$r['loan_id']; ?>" class="btn btn-light border" title="View"><i class="fa-solid fa-eye"></i></a>
                        </div>
                    </td>
                </tr>

                <!-- arrears action modal -->
                <div class="modal fade" id="arrearsModal<?php echo (int)$r['loan_id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                        <form method="post" action="overdue-loans.php">
                            <input type="hidden" name="action" value="log_arrears">
                            <input type="hidden" name="loan_id" value="<?php echo (int)$r['loan_id']; ?>">
                            <input type="hidden" name="customer_id" value="<?php echo (int)$r['customer_id']; ?>">
                            <input type="hidden" name="overdue_amount" value="<?php echo $overdue; ?>">
                            <input type="hidden" name="days_overdue" value="<?php echo $days; ?>">
                            <div class="modal-header"><h5 class="modal-title">Follow-up — <?php echo Helpers::e($r['loan_code']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">Action Taken</label>
                                    <select class="form-select" name="action_taken" required>
                                        <option value="soft_call">Soft Call</option>
                                        <option value="sms_reminder">SMS Reminder</option>
                                        <option value="field_visit">Field Visit</option>
                                        <option value="formal_warning">Formal Warning</option>
                                        <option value="penalty_applied">Penalty Applied</option>
                                        <option value="legal_action">Legal Action</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Details</label>
                                    <textarea class="form-control" name="action_details" rows="2" placeholder="Notes on the conversation / visitÃ¦"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Follow-up Date</label>
                                    <input type="date" class="form-control" name="follow_up_date" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>">
                                </div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-1"></i>Log Action</button></div>
                        </form>
                    </div></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="8" class="table-empty"><i class="fa-regular fa-circle-check mb-2 d-block" style="font-size:1.8rem;color:var(--green);"></i>No overdue loans — portfolio is current.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>