<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'hr']);

$page_title = 'Attendance Management';

$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$sqlDate = $conn->real_escape_string($date);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $date = $_POST['attendance_date'] ?? date('Y-m-d');
    $sqlDate = $conn->real_escape_string($date);
    $staffIds = $_POST['staff_id'] ?? [];
    $conn->begin_transaction();
    try {
        foreach ($staffIds as $sid) {
            $sid = (int)$sid;
            $checkIn = trim($_POST['check_in'][$sid] ?? '') ?: null;
            $checkOut = trim($_POST['check_out'][$sid] ?? '') ?: null;
            $status = $_POST['status'][$sid] ?? 'absent';
            $notes = trim($_POST['notes'][$sid] ?? '');
            $hours = null;
            if ($checkIn && $checkOut && $checkIn < $checkOut) {
                $hours = round((strtotime($checkOut) - strtotime($checkIn)) / 3600, 2);
            }
            $exists = (int)$conn->query("SELECT COUNT(*) FROM attendance WHERE staff_id = $sid AND attendance_date = '$sqlDate'")->fetch_row()[0];
            if ($exists) {
                $stmt = $conn->prepare("UPDATE attendance SET check_in = ?, check_out = ?, hours_worked = ?, status = ?, notes = ? WHERE staff_id = ? AND attendance_date = ?");
                $stmt->bind_param('ssdssis', $checkIn, $checkOut, $hours, $status, $notes, $sid, $date);
                $stmt->execute();
            } else {
                $stmt = $conn->prepare("INSERT INTO attendance (staff_id, attendance_date, check_in, check_out, hours_worked, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param('isssdss', $sid, $date, $checkIn, $checkOut, $hours, $status, $notes);
                $stmt->execute();
            }
        }
        $conn->commit();
        logAudit(currentUserId(), 'ATTENDANCE_SAVE', 'attendance', 0, null, json_encode(['date' => $date, 'staff' => count($staffIds)]));
        flash('success', 'Attendance saved for ' . count($staffIds) . ' staff members.');
    } catch (Throwable $e) {
        $conn->rollback();
        flash('error', 'Could not save attendance: ' . $e->getMessage());
    }
    redirect('attendance-management.php?date=' . urlencode($date));
}

$staff = $conn->query(
    "SELECT s.* FROM staff s WHERE s.status = 'active' ORDER BY s.staff_code"
)->fetch_all(MYSQLI_ASSOC);

$existing = [];
foreach ($conn->query("SELECT * FROM attendance WHERE attendance_date = '$sqlDate'")->fetch_all(MYSQLI_ASSOC) as $a) {
    $existing[(int)$a['staff_id']] = $a;
}

$todayCounts = $conn->query(
    "SELECT status, COUNT(*) AS cnt FROM attendance WHERE attendance_date = '$sqlDate' GROUP BY status"
)->fetch_all(MYSQLI_ASSOC);
$counts = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0, 'holiday' => 0];
foreach ($todayCounts as $row) {
    $counts[$row['status']] = (int)$row['cnt'];
}

$month = substr($date, 0, 7);
$summary = $conn->query(
    "SELECT s.staff_id, s.first_name, s.last_name, s.staff_code,
            SUM(a.status = 'present') AS present, SUM(a.status = 'late') AS late,
            SUM(a.status = 'absent') AS absent, SUM(a.status = 'leave') AS leave_days,
            SUM(a.status = 'holiday') AS holidays, COALESCE(SUM(a.hours_worked),0) AS hours
     FROM staff s
     LEFT JOIN attendance a ON a.staff_id = s.staff_id AND DATE_FORMAT(a.attendance_date, '%Y-%m') = '$month'
     WHERE s.status = 'active'
     GROUP BY s.staff_id ORDER BY s.staff_code"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Attendance Management</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="staff-management.php">Staff</a></li>
                <li class="breadcrumb-item active">Attendance</li>
            </ol>
        </nav>
    </div>
    <form method="get" action="attendance-management.php" class="d-flex gap-2 align-items-center">
        <input type="date" class="form-control form-control-sm" name="date" value="<?php echo $date; ?>" style="width:auto;">
        <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-calendar-day me-1"></i>Go</button>
    </form>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-user-check"></i></div><div><span class="stat-label">Present</span><span class="stat-value"><?php echo $counts['present']; ?></span><small class="stat-sub"><?php echo Helpers::dateFmt($date); ?></small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon amber"><i class="fa-solid fa-user-clock"></i></div><div><span class="stat-label">Late</span><span class="stat-value"><?php echo $counts['late']; ?></span><small class="stat-sub">checked in late</small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon red"><i class="fa-solid fa-user-xmark"></i></div><div><span class="stat-label">Absent</span><span class="stat-value"><?php echo $counts['absent']; ?></span><small class="stat-sub">no check-in</small></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon blue"><i class="fa-solid fa-umbrella-beach"></i></div><div><span class="stat-label">On Leave</span><span class="stat-value"><?php echo $counts['leave']; ?></span><small class="stat-sub">+ <?php echo $counts['holiday']; ?> holidays</small></div></div></div>
</div>

<form method="post" action="attendance-management.php">
    <div class="card table-card mb-3">
        <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-clock me-2" style="color:var(--accent-600);"></i>Daily Register — <?php echo Helpers::dateFmt($date); ?></h6></div>
        <div class="card-body">
            <input type="hidden" name="attendance_date" value="<?php echo $date; ?>">
            <table class="table table-hover mb-0">
                <thead><tr><th>Staff</th><th style="width:130px;">Check In</th><th style="width:130px;">Check Out</th><th style="width:140px;">Status</th><th>Notes</th></tr></thead>
                <tbody>
                <?php foreach ($staff as $s):
                    $a = $existing[(int)$s['staff_id']] ?? null; ?>
                    <tr>
                        <td>
                            <div class="cell-main"><?php echo Helpers::e($s['first_name'] . ' ' . $s['last_name']); ?></div>
                            <div class="cell-sub"><?php echo Helpers::e($s['staff_code']); ?> · <?php echo Helpers::e(ucfirst(str_replace('_', ' ', $s['position']))); ?></div>
                        </td>
                        <td><input type="time" class="form-control form-control-sm" name="check_in[<?php echo (int)$s['staff_id']; ?>]" value="<?php echo $a['check_in'] ?? ''; ?>" onchange="autoStatus(this)"></td>
                        <td><input type="time" class="form-control form-control-sm" name="check_out[<?php echo (int)$s['staff_id']; ?>]" value="<?php echo $a['check_out'] ?? ''; ?>"></td>
                        <td>
                            <select class="form-select form-select-sm" name="status[<?php echo (int)$s['staff_id']; ?>]" data-staff="<?php echo (int)$s['staff_id']; ?>">
                                <?php foreach (['present', 'late', 'absent', 'leave', 'holiday'] as $st): ?>
                                    <option value="<?php echo $st; ?>" <?php echo ($a['status'] ?? 'absent') === $st ? 'selected' : ''; ?>><?php echo ucfirst($st); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input class="form-control form-control-sm" name="notes[<?php echo (int)$s['staff_id']; ?>]" value="<?php echo Helpers::e($a['notes'] ?? ''); ?>"></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$staff): ?><tr><td colspan="5" class="table-empty">No active staff yet — <a href="staff-management.php">add staff first</a>.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer text-end">
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk me-1"></i>Save Attendance</button>
        </div>
    </div>
</form>

<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-calendar-range me-2" style="color:var(--accent-600);"></i>Monthly Summary — <?php echo date('F Y', strtotime($month . '-01')); ?></h6></div>
    <div class="card-body">
        <table class="table table-hover mb-0" data-datatable>
            <thead><tr><th>Staff</th><th class="text-end">Present</th><th class="text-end">Late</th><th class="text-end">Absent</th><th class="text-end">Leave</th><th class="text-end">Holidays</th><th class="text-end">Hours</th></tr></thead>
            <tbody>
            <?php foreach ($summary as $r): ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($r['first_name'] . ' ' . $r['last_name']); ?> <span class="cell-sub">(<?php echo Helpers::e($r['staff_code']); ?>)</span></td>
                    <td class="text-end fw-semibold text-success"><?php echo (int)$r['present']; ?></td>
                    <td class="text-end text-warning"><?php echo (int)$r['late']; ?></td>
                    <td class="text-end text-danger"><?php echo (int)$r['absent']; ?></td>
                    <td class="text-end"><?php echo (int)$r['leave_days']; ?></td>
                    <td class="text-end"><?php echo (int)$r['holidays']; ?></td>
                    <td class="text-end fw-semibold"><?php echo number_format((float)$r['hours'], 1); ?>h</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function autoStatus(input) {
    if (!input.value) return;
    var row = input.closest('tr');
    var sel = row.querySelector('select[name^="status["]');
    if (!sel || !['present', 'late'].includes(sel.value)) return;
    var mins = input.value.split(':').map(Number);
    var total = (mins[0] || 0) * 60 + (mins[1] || 0);
    if (total === 0) return;
    var lateAt = 9 * 60;
    if (total > lateAt && sel.value !== 'late') sel.value = 'late';
    if (total <= lateAt && sel.value !== 'present' && sel.value === 'late') sel.value = 'present';
}
</script>
<?php include 'includes/footer.php'; ?>