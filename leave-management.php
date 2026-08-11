<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'hr']);

$page_title = 'Leave Management';

$LEAVE_ENTITLEMENTS = ['annual' => 24, 'sick' => 10, 'maternity' => 90, 'paternity' => 10, 'emergency' => 5, 'unpaid' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'create') {
        $staffId = (int)$_POST['staff_id'];
        $type = $_POST['leave_type'] ?? 'annual';
        $start = $_POST['start_date'] ?? '';
        $end = $_POST['end_date'] ?? '';
        $reason = trim($_POST['reason'] ?? '');
        if ($staffId <= 0 || $start === '' || $end === '' || $reason === '') {
            flash('error', 'Staff, dates and reason are required.');
        } elseif (strtotime($end) < strtotime($start)) {
            flash('error', 'End date cannot be before start date.');
        } else {
            $days = ((strtotime($end) - strtotime($start)) / 86400) + 1;
            $stmt = $conn->prepare(
                "INSERT INTO leave_requests (staff_id, leave_type, start_date, end_date, total_days, reason, status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())"
            );
            $stmt->bind_param('isssis', $staffId, $type, $start, $end, $days, $reason);
            $stmt->execute();
            logAudit(currentUserId(), 'LEAVE_CREATE', 'leave_requests', $conn->insert_id);
            flash('success', "Leave request submitted for " . $days . " day(s) — pending approval.");
        }
    } elseif ($mode === 'decide') {
        $id = (int)$_POST['leave_id'];
        $status = $_POST['decision'] === 'approve' ? 'approved' : 'rejected';
        $comments = trim($_POST['comments'] ?? '');
        $stmt = $conn->prepare("UPDATE leave_requests SET status = ?, approved_by = ?, approved_at = NOW(), comments = ? WHERE leave_id = ? AND status = 'pending'");
        $reviewer = currentUserId();
        $stmt->bind_param('sisi', $status, $reviewer, $comments, $id);
        $stmt->execute();
        if ($conn->affected_rows > 0) {
            logAudit(currentUserId(), 'LEAVE_' . strtoupper($status), 'leave_requests', $id);
            flash('success', 'Leave request ' . ($status === 'approved' ? 'approved' : 'rejected') . '.');
        } else {
            flash('warning', 'Only pending requests can be decided.');
        }
    }
    redirect('leave-management.php');
}

$filterStatus = $_GET['status'] ?? 'all';
$where = '1=1';
if ($filterStatus !== 'all') {
    $where .= " AND lr.status = '" . $conn->real_escape_string($filterStatus) . "'";
}

$requests = $conn->query(
    "SELECT lr.*, s.first_name, s.last_name, s.staff_code, s.id_number,
            u.first_name AS a_first, u.last_name AS a_last
     FROM leave_requests lr
     JOIN staff s ON s.staff_id = lr.staff_id
     LEFT JOIN users u ON u.user_id = lr.approved_by
     WHERE $where ORDER BY lr.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

$staff = $conn->query("SELECT staff_id, staff_code, first_name, last_name, position FROM staff WHERE status = 'active' ORDER BY staff_code")->fetch_all(MYSQLI_ASSOC);

/* balance per staff: entitlement minus approved used-days */
$balances = $conn->query(
    "SELECT s.staff_id, s.first_name, s.last_name, lr.leave_type,
            SUM(lr.total_days) AS used_days
     FROM staff s
     LEFT JOIN leave_requests lr ON lr.staff_id = s.staff_id AND lr.status = 'approved'
     WHERE s.status = 'active'
     GROUP BY s.staff_id, lr.leave_type"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Leave Management</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="staff-management.php">Staff</a></li>
                <li class="breadcrumb-item active">Leave Management</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal"><i class="fa-solid fa-plus me-1"></i>New Leave Request</button>
</div>

<div class="card table-card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="card-title mb-0"><i class="fa-solid fa-umbrella-beach me-2" style="color:var(--accent-600);"></i>Leave Balances</h6>
        <div class="btn-group btn-group-sm">
            <a href="?status=all" class="btn btn-<?php echo $filterStatus === 'all' ? 'primary' : 'light border'; ?>">All</a>
            <a href="?status=pending" class="btn btn-<?php echo $filterStatus === 'pending' ? 'primary' : 'light border'; ?>">Pending</a>
            <a href="?status=approved" class="btn btn-<?php echo $filterStatus === 'approved' ? 'primary' : 'light border'; ?>">Approved</a>
            <a href="?status=rejected" class="btn btn-<?php echo $filterStatus === 'rejected' ? 'primary' : 'light border'; ?>">Rejected</a>
        </div>
    </div>
    <div class="card-body">
        <table class="table table-sm table-hover mb-0" data-datatable>
            <thead><tr><th>Staff</th><?php foreach (array_keys($LEAVE_ENTITLEMENTS) as $t): ?><th class="text-end"><?php echo ucfirst($t); ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach (array_unique(array_map(fn($b) => $b['staff_id'], $balances)) as $sid):
                $name = $balances[0]['first_name']; foreach ($balances as $b) { if ((int)$b['staff_id'] === (int)$sid) { $name = $b['first_name'] . ' ' . $b['last_name']; break; } } ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($name); ?></td>
                    <?php foreach ($LEAVE_ENTITLEMENTS as $t => $ent):
                        $used = 0; foreach ($balances as $b) { if ((int)$b['staff_id'] === (int)$sid && $b['leave_type'] === $t) { $used = (int)$b['used_days']; break; } }
                        $left = $ent - $used; ?>
                        <td class="text-end"><span class="<?php echo $left < 0 ? 'text-danger fw-semibold' : ($left <= 2 ? 'text-warning fw-semibold' : ''); ?>"><?php echo $left; ?></span> <span class="cell-sub">/ <?php echo $ent; ?></span></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-list-check me-2" style="color:var(--accent-600);"></i>Leave Requests</h6></div>
    <div class="card-body">
        <table class="table table-hover mb-0" data-datatable>
            <thead><tr><th>Staff</th><th>Type</th><th>Dates</th><th class="text-end">Days</th><th>Status</th><th>Decided By</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td><div class="cell-main"><?php echo Helpers::e($r['first_name'] . ' ' . $r['last_name']); ?></div><div class="cell-sub"><?php echo Helpers::e($r['staff_code']); ?></div></td>
                    <td><span class="badge badge-blue"><?php echo Helpers::e(ucfirst($r['leave_type'])); ?></span></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($r['start_date']); ?> → <?php echo Helpers::dateFmt($r['end_date']); ?></td>
                    <td class="text-end fw-semibold"><?php echo (int)$r['total_days']; ?></td>
                    <td><span class="badge <?php echo match ($r['status']) { 'approved' => 'badge-green', 'rejected' => 'badge-red', default => 'badge-amber' }; ?>"><?php echo Helpers::e(ucfirst($r['status'])); ?></span></td>
                    <td class="cell-sub"><?php echo $r['a_first'] ? Helpers::e($r['a_first'] . ' ' . $r['a_last']) : '—'; ?></td>
                    <td class="text-end">
                        <?php if ($r['status'] === 'pending'): ?>
                        <div class="btn-group btn-group-sm" role="group">
                            <form method="post" action="leave-management.php" class="d-inline"><input type="hidden" name="mode" value="decide"><input type="hidden" name="leave_id" value="<?php echo (int)$r['leave_id']; ?>"><input type="hidden" name="decision" value="approve"><button class="btn btn-success" title="Approve"><i class="fa-solid fa-check"></i></button></form>
                            <button class="btn btn-danger-outline border" data-bs-toggle="modal" data-bs-target="#rejectModal<?php echo (int)$r['leave_id']; ?>" title="Reject"><i class="fa-solid fa-xmark"></i></button>
                        </div>

                        <div class="modal fade" id="rejectModal<?php echo (int)$r['leave_id']; ?>" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                                <form method="post" action="leave-management.php">
                                    <input type="hidden" name="mode" value="decide">
                                    <input type="hidden" name="leave_id" value="<?php echo (int)$r['leave_id']; ?>">
                                    <input type="hidden" name="decision" value="reject">
                                    <div class="modal-header"><h5 class="modal-title">Reject leave — <?php echo Helpers::e($r['first_name'] . ' ' . $r['last_name']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                    <div class="modal-body">
                                        <label class="form-label">Comments</label>
                                        <textarea class="form-control" name="comments" rows="3" placeholder="Reason for rejectionÃ¦"></textarea>
                                    </div>
                                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger" type="submit">Reject</button></div>
                                </form>
                            </div></div>
                        </div>
                        <?php elseif ($r['comments']): ?><small class="text-muted" title="<?php echo Helpers::e($r['comments']); ?>"><i class="fa-regular fa-comment me-1"></i><?php echo Helpers::e(mb_strimwidth($r['comments'], 0, 30, 'Ã¦')); ?></small><?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$requests): ?><tr><td colspan="7" class="table-empty">No leave requests found</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post" action="leave-management.php">
            <input type="hidden" name="mode" value="create">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-umbrella-beach me-2" style="color:var(--accent-600);"></i>New Leave Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Staff Member</label>
                    <select class="form-select" name="staff_id" required>
                        <option value="">SelectÃ¦</option>
                        <?php foreach ($staff as $s): ?><option value="<?php echo (int)$s['staff_id']; ?>"><?php echo Helpers::e($s['first_name'] . ' ' . $s['last_name']); ?> (<?php echo Helpers::e($s['staff_code']); ?>)</option><?php endforeach; ?>
                    </select>
                </div>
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