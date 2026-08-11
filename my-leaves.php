<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole();

$page_title = 'My Leave Requests';

/* current staff record linked to this user account (or created by self) */
$myStaff = $conn->query("SELECT * FROM staff WHERE user_id = " . (int)currentUserId())->fetch_assoc();

$LEAVE_ENTITLEMENTS = ['annual' => 24, 'sick' => 10, 'maternity' => 90, 'paternity' => 10, 'emergency' => 5, 'unpaid' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $myStaff) {
    $type = $_POST['leave_type'] ?? 'annual';
    $start = $_POST['start_date'] ?? '';
    $end = $_POST['end_date'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    if ($start === '' || $end === '' || $reason === '') {
        flash('error', 'Dates and reason are required.');
    } elseif (strtotime($end) < strtotime($start)) {
        flash('error', 'End date cannot be before start date.');
    } else {
        $days = ((strtotime($end) - strtotime($start)) / 86400) + 1;
        $staffId = (int)$myStaff['staff_id'];
        $stmt = $conn->prepare("INSERT INTO leave_requests (staff_id, leave_type, start_date, end_date, total_days, reason, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
        $stmt->bind_param('isssis', $staffId, $type, $start, $end, $days, $reason);
        $stmt->execute();
        logAudit(currentUserId(), 'LEAVE_SELF_REQUEST', 'leave_requests', $conn->insert_id);
        flash('success', 'Leave request submitted for review.');
        redirect('my-leaves.php');
    }
}

if (!$myStaff) {
    include 'includes/header.php';
    ?>
    <div class="page-title-box mb-3">
        <h4 class="page-title mb-1">My Leave Requests</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0"><li class="breadcrumb-item"><a href="index.php">Home</a></li><li class="breadcrumb-item active">My Leave Requests</li></ol>
        </nav>
    </div>
    <div class="card">
        <div class="card-body text-center py-5 text-muted">
            <i class="fa-solid fa-user-slash mb-3 d-block" style="font-size:2rem;color:var(--text-faint);"></i>
            No staff record is linked to your account. Ask HR to link you to a staff profile in
            <a href="staff-management.php">Staff Management</a>.
        </div>
    </div>
    <?php
    include 'includes/footer.php';
    exit;
}

/* balances */
$usedByType = [];
foreach ($conn->query("SELECT leave_type, SUM(total_days) AS days FROM leave_requests WHERE staff_id = " . (int)$myStaff['staff_id'] . " AND status = 'approved' GROUP BY leave_type")->fetch_all(MYSQLI_ASSOC) as $u) {
    $usedByType[$u['leave_type']] = (int)$u['days'];
}

$myLeaves = $conn->query(
    "SELECT lr.*, u.first_name AS a_first, u.last_name AS a_last
     FROM leave_requests lr
     LEFT JOIN users u ON u.user_id = lr.approved_by
     WHERE lr.staff_id = " . (int)$myStaff['staff_id'] . "
     ORDER BY lr.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">My Leave Requests</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">My Leave Requests</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#requestModal"><i class="fa-solid fa-plus me-1"></i>Request Leave</button>
</div>

<div class="row g-3 mb-3">
    <?php foreach ($LEAVE_ENTITLEMENTS as $type => $ent): $left = $ent - ($usedByType[$type] ?? 0); ?>
    <div class="col-md-2 col-6">
        <div class="stat-card">
            <div><span class="stat-label"><?php echo ucfirst($type); ?></span>
            <span class="stat-value <?php echo $left < 0 ? 'text-danger' : ($left <= 2 ? 'text-warning' : ''); ?>" style="font-size:1.6rem;"><?php echo $left; ?></span>
            <small class="stat-sub">of <?php echo $ent; ?> days used <?php echo $usedByType[$type] ?? 0; ?></small></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-plane-departure me-2" style="color:var(--accent-600);"></i>My Requests</h6></div>
    <div class="card-body">
        <table class="table table-hover mb-0" data-datatable>
            <thead><tr><th>Requested</th><th>Type</th><th>Dates</th><th class="text-end">Days</th><th>Status</th><th>Decided By</th></tr></thead>
            <tbody>
            <?php foreach ($myLeaves as $r): ?>
                <tr>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($r['created_at']); ?></td>
                    <td><span class="badge badge-blue"><?php echo Helpers::e(ucfirst($r['leave_type'])); ?></span></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($r['start_date']); ?> → <?php echo Helpers::dateFmt($r['end_date']); ?></td>
                    <td class="text-end fw-semibold"><?php echo (int)$r['total_days']; ?></td>
                    <td><span class="badge <?php echo match ($r['status']) { 'approved' => 'badge-green', 'rejected' => 'badge-red', default => 'badge-amber' }; ?>"><?php echo Helpers::e(ucfirst($r['status'])); ?></span></td>
                    <td class="cell-sub"><?php echo $r['a_first'] ? Helpers::e($r['a_first'] . ' ' . $r['a_last']) : '—'; ?>
                        <?php if ($r['comments']): ?><div class="text-muted mt-1"><i class="fa-regular fa-comment me-1"></i><?php echo Helpers::e($r['comments']); ?></div><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$myLeaves): ?><tr><td colspan="6" class="table-empty">You have not requested any leave yet</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="requestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post" action="my-leaves.php">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-plane-departure me-2" style="color:var(--accent-600);"></i>Request Leave</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Leave Type</label>
                    <select class="form-select" name="leave_type">
                        <?php foreach (array_keys($LEAVE_ENTITLEMENTS) as $t): ?><option value="<?php echo $t; ?>"><?php echo ucfirst($t); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label">Start Date</label><input type="date" class="form-control" name="start_date" required></div>
                    <div class="col-6"><label class="form-label">End Date</label><input type="date" class="form-control" name="end_date" required></div>
                </div>
                <div class="mb-3"><label class="form-label">Reason</label><textarea class="form-control" name="reason" rows="2" required></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1"></i>Submit</button></div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>