<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'hr']);

$page_title = 'Payroll Management';

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$monthStart = $month . '-01';
$monthEnd = date('Y-m-t', strtotime($monthStart));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'generate') {
        $month = $_POST['month'] ?? date('Y-m');
        $monthStart = $month . '-01';
        $staff = $conn->query("SELECT * FROM staff WHERE status = 'active'")->fetch_all(MYSQLI_ASSOC);
        $generated = 0;
        $conn->begin_transaction();
        try {
            foreach ($staff as $s) {
                $exists = (int)$conn->query("SELECT COUNT(*) FROM payroll WHERE staff_id = " . (int)$s['staff_id'] . " AND payroll_month = '$monthStart'")->fetch_row()[0];
                if ($exists) continue;
                $next = (int)$conn->query("SELECT COALESCE(MAX(CAST(SUBSTRING(payroll_code, 3) AS UNSIGNED)), 0) + 1 FROM payroll")->fetch_row()[0];
                $code = 'PR' . str_pad($next, 6, '0', STR_PAD_LEFT);
                $sId = (int)$s['staff_id'];
                $salary = (float)$s['salary'];
                $stmt = $conn->prepare("INSERT INTO payroll (payroll_code, staff_id, payroll_month, basic_salary, allowances, bonuses, deductions, net_salary, status, created_by) VALUES (?, ?, ?, ?, 0, 0, 0, ?, 'pending', ?)");
                $net = $salary;
                $pCreator = currentUserId();
                $stmt->bind_param('siddii', $code, $sId, $monthStart, $salary, $net, $pCreator);
                $stmt->execute();
                $generated++;
            }
            $conn->commit();
            logAudit(currentUserId(), 'PAYROLL_GENERATE', 'payroll', 0, null, json_encode(['month' => $month, 'created' => $generated]));
            flash('success', "Payroll generated for $generated staff member(s).");
        } catch (Throwable $e) {
            $conn->rollback();
            flash('error', 'Could not generate payroll: ' . $e->getMessage());
        }
        redirect('payroll-management.php?month=' . urlencode($month));
    }

    $payrollId = (int)($_POST['payroll_id'] ?? 0);

    if ($mode === 'update') {
        $allow = (float)($_POST['allowances'] ?? 0);
        $bonus = (float)($_POST['bonuses'] ?? 0);
        $deduct = (float)($_POST['deductions'] ?? 0);
        $stmt = $conn->prepare("SELECT basic_salary FROM payroll WHERE payroll_id = ?");
        $stmt->bind_param('i', $payrollId);
        $stmt->execute();
        $basic = (float)$stmt->get_result()->fetch_assoc()['basic_salary'];
        $net = $basic + $allow + $bonus - $deduct;
        $stmt = $conn->prepare("UPDATE payroll SET allowances = ?, bonuses = ?, deductions = ?, net_salary = ? WHERE payroll_id = ? AND status = 'pending'");
        $stmt->bind_param('dddii', $allow, $bonus, $deduct, $net, $payrollId);
        $stmt->execute();
        if ($conn->affected_rows > 0) {
            logAudit(currentUserId(), 'PAYROLL_UPDATE', 'payroll', $payrollId);
            flash('success', 'Payroll entry updated.');
        } else {
            flash('warning', 'Only pending payroll entries can be edited.');
        }
    } elseif ($mode === 'process') {
        $stmt = $conn->prepare("UPDATE payroll SET status = 'processed' WHERE payroll_id = ? AND status = 'pending'");
        $stmt->bind_param('i', $payrollId);
        $stmt->execute();
        logAudit(currentUserId(), 'PAYROLL_PROCESS', 'payroll', $payrollId);
        flash('success', 'Payroll marked as processed.');
    } elseif ($mode === 'pay') {
        $method = $_POST['payment_method'] ?? 'bank_transfer';
        $reference = trim($_POST['payment_reference'] ?? '');
        $payDate = $_POST['payment_date'] ?? date('Y-m-d');
        $stmt = $conn->prepare("UPDATE payroll SET status = 'paid', payment_method = ?, payment_reference = ?, payment_date = ? WHERE payroll_id = ? AND status = 'processed'");
        $stmt->bind_param('sssi', $method, $reference, $payDate, $payrollId);
        $stmt->execute();
        if ($conn->affected_rows > 0) {
            logAudit(currentUserId(), 'PAYROLL_PAID', 'payroll', $payrollId);
            flash('success', 'Payment recorded.');
        } else {
            flash('warning', 'Only processed payroll entries can be paid.');
        }
    }
    redirect('payroll-management.php?month=' . urlencode($month));
}

$rows = $conn->query(
    "SELECT p.*, s.first_name, s.last_name, s.staff_code, s.bank_name, s.bank_account, s.position
     FROM payroll p JOIN staff s ON s.staff_id = p.staff_id
     WHERE p.payroll_month = '$monthStart'
     ORDER BY s.staff_code"
)->fetch_all(MYSQLI_ASSOC);

$totalNet = array_sum(array_map(fn($r) => (float)$r['net_salary'], $rows));
$totalPaid = array_sum(array_map(fn($r) => (float)$r['net_salary'], array_filter($rows, fn($r) => $r['status'] === 'paid')));
$countPaid = count(array_filter($rows, fn($r) => $r['status'] === 'paid'));
$countAll = count($rows);

$prevMonths = [];
for ($i = 1; $i <= 6; $i++) {
    $prevMonths[] = date('Y-m', strtotime("-$i months"));
}

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Payroll Management</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="staff-management.php">Staff</a></li>
                <li class="breadcrumb-item active">Payroll</li>
            </ol>
        </nav>
    </div>
    <form method="get" action="payroll-management.php" class="d-flex gap-2 align-items-center">
        <select class="form-select form-select-sm" name="month" style="width:auto;" onchange="this.form.submit()">
            <option value="<?php echo date('Y-m'); ?>"><?php echo date('F Y'); ?></option>
            <?php foreach ($prevMonths as $m): ?>
                <option value="<?php echo $m; ?>" <?php echo $month === $m ? 'selected' : ''; ?>><?php echo date('F Y', strtotime($m . '-01')); ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#generateModal" type="button"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Generate</button>
    </form>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon accent"><i class="fa-solid fa-coins"></i></div><div><span class="stat-label">Net Payroll</span><span class="stat-value"><?php echo Helpers::money($totalNet); ?></span><small class="stat-sub"><?php echo date('F Y', strtotime($monthStart)); ?></small></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-money-bill-wave"></i></div><div><span class="stat-label">Paid Out</span><span class="stat-value"><?php echo Helpers::money($totalPaid); ?></span><small class="stat-sub"><?php echo $countPaid; ?> of <?php echo $countAll; ?> entries paid</small></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon blue"><i class="fa-solid fa-users"></i></div><div><span class="stat-label">Staff on Payroll</span><span class="stat-value"><?php echo $countAll; ?></span><small class="stat-sub">avg net <?php echo $countAll ? Helpers::money($totalNet / $countAll) : Helpers::money(0); ?></small></div></div></div>
</div>

<div class="card table-card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-file-invoice-dollar me-2" style="color:var(--accent-600);"></i>Run — <?php echo date('F Y', strtotime($monthStart)); ?></h6></div>
    <div class="card-body">
        <table class="table table-hover mb-0" data-datatable>
            <thead><tr><th>Staff</th><th>Position</th><th class="text-end">Basic</th><th class="text-end">Allowances</th><th class="text-end">Bonuses</th><th class="text-end">Deductions</th><th class="text-end">Net</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><div class="cell-main"><?php echo Helpers::e($r['first_name'] . ' ' . $r['last_name']); ?></div><div class="cell-sub"><?php echo Helpers::e($r['staff_code']); ?></div></td>
                    <td class="cell-sub"><?php echo Helpers::e(ucfirst(str_replace('_', ' ', $r['position']))); ?></td>
                    <td class="text-end"><?php echo Helpers::money($r['basic_salary']); ?></td>
                    <td class="text-end"><?php echo Helpers::money($r['allowances']); ?></td>
                    <td class="text-end"><?php echo Helpers::money($r['bonuses']); ?></td>
                    <td class="text-end text-danger">-<?php echo Helpers::money($r['deductions']); ?></td>
                    <td class="text-end fw-bold"><?php echo Helpers::money($r['net_salary']); ?></td>
                    <td><span class="badge <?php echo match ($r['status']) { 'paid' => 'badge-green', 'processed' => 'badge-blue', default => 'badge-amber' }; ?>"><?php echo Helpers::e(ucfirst($r['status'])); ?></span></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm" role="group">
                            <?php if ($r['status'] === 'pending'): ?>
                                <button class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editPayroll<?php echo (int)$r['payroll_id']; ?>" title="Adjust"><i class="fa-solid fa-sliders"></i></button>
                                <form method="post" action="payroll-management.php" class="d-inline" data-confirm="Process this payroll entry?"><input type="hidden" name="mode" value="process"><input type="hidden" name="payroll_id" value="<?php echo (int)$r['payroll_id']; ?>"><button class="btn btn-success" title="Process (ready to pay)"><i class="fa-solid fa-check"></i></button></form>
                            <?php elseif ($r['status'] === 'processed'): ?>
                                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#payPayroll<?php echo (int)$r['payroll_id']; ?>" title="Record payment"><i class="fa-solid fa-money-bill-wave me-1"></i>Pay</button>
                            <?php elseif ($r['status'] === 'paid'): ?>
                                <span class="text-muted small"><?php echo Helpers::dateFmt($r['payment_date']); ?> · <?php echo Helpers::e($r['payment_reference'] ?? '—'); ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>

                <?php if ($r['status'] === 'pending'): ?>
                <div class="modal fade" id="editPayroll<?php echo (int)$r['payroll_id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                        <form method="post" action="payroll-management.php">
                            <input type="hidden" name="mode" value="update">
                            <input type="hidden" name="payroll_id" value="<?php echo (int)$r['payroll_id']; ?>">
                            <input type="hidden" name="month" value="<?php echo $month; ?>">
                            <div class="modal-header"><h5 class="modal-title">Adjust — <?php echo Helpers::e($r['first_name'] . ' ' . $r['last_name']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="align-items-center d-flex justify-content-between alert alert-light border small py-2 mb-3">
                                    <span class="text-muted">Basic salary (auto)</span><span class="fw-bold"><?php echo Helpers::money($r['basic_salary']); ?></span>
                                </div>
                                <div class="row g-3">
                                    <div class="col-4"><label class="form-label">Allowances</label><input type="number" step="0.01" min="0" class="form-control" name="allowances" value="<?php echo $r['allowances']; ?>"></div>
                                    <div class="col-4"><label class="form-label">Bonuses</label><input type="number" step="0.01" min="0" class="form-control" name="bonuses" value="<?php echo $r['bonuses']; ?>"></div>
                                    <div class="col-4"><label class="form-label">Deductions</label><input type="number" step="0.01" min="0" class="form-control" name="deductions" value="<?php echo $r['deductions']; ?>"></div>
                                </div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
                        </form>
                    </div></div>
                </div>
                <?php endif; ?>

                <?php if ($r['status'] === 'processed'): ?>
                <div class="modal fade" id="payPayroll<?php echo (int)$r['payroll_id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                        <form method="post" action="payroll-management.php">
                            <input type="hidden" name="mode" value="pay">
                            <input type="hidden" name="payroll_id" value="<?php echo (int)$r['payroll_id']; ?>">
                            <input type="hidden" name="month" value="<?php echo $month; ?>">
                            <div class="modal-header"><h5 class="modal-title">Pay — <?php echo Helpers::e($r['first_name'] . ' ' . $r['last_name']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="alert alert-light border small py-2 d-flex justify-content-between align-items-center mb-3"><span class="text-muted">Net to pay</span><span class="fw-bold fs-6"><?php echo Helpers::money($r['net_salary']); ?></span></div>
                                <?php if ($r['bank_name']): ?><p class="text-muted small mb-3"><i class="fa-solid fa-building-columns me-1"></i><?php echo Helpers::e($r['bank_name']); ?> · <?php echo Helpers::e($r['bank_account']); ?></p><?php endif; ?>
                                <div class="row g-3">
                                    <div class="col-6"><label class="form-label">Payment Date</label><input type="date" class="form-control" name="payment_date" value="<?php echo date('Y-m-d'); ?>"></div>
                                    <div class="col-6"><label class="form-label">Method</label>
                                        <select class="form-select" name="payment_method"><option value="bank_transfer">Bank Transfer</option><option value="cash">Cash</option><option value="cheque">Cheque</option></select>
                                    </div>
                                    <div class="col-12"><label class="form-label">Reference</label><input class="form-control" name="payment_reference" placeholder="TXN / cheque number"></div>
                                </div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-money-bill-wave me-1"></i>Confirm Payment</button></div>
                        </form>
                    </div></div>
                </div>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="9" class="table-empty">
                    No payroll for <?php echo date('F Y', strtotime($monthStart)); ?>.
                    <button class="btn btn-sm btn-primary ms-2" data-bs-toggle="modal" data-bs-target="#generateModal"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Generate Now</button>
                </td></tr>
            <?php endif; ?>
            </tbody>
            <?php if ($rows): ?>
            <tfoot>
                <tr class="table-light fw-bold">
                    <td colspan="6" class="text-end">Totals</td>
                    <td class="text-end"><?php echo Helpers::money($totalNet); ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<div class="modal fade" id="generateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post" action="payroll-management.php">
            <input type="hidden" name="mode" value="generate">
            <input type="hidden" name="month" value="<?php echo date('Y-m'); ?>">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-wand-magic-sparkles me-2" style="color:var(--accent-600);"></i>Generate Payroll</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p>Generate payroll for <strong><?php echo date('F Y'); ?></strong> from all active staff salaries. Existing entries for this month are skipped.</p>
                <div class="text-muted small"><i class="fa-solid fa-circle-info me-1"></i>You can adjust allowances, bonuses and deductions per entry afterwards.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Generate</button></div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>