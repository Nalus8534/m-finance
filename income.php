<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager', 'cashier']);

$page_title = 'Income';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'create') {
        $categoryId = (int)$_POST['category_id'];
        $date = $_POST['income_date'] ?? date('Y-m-d');
        $amount = (float)($_POST['amount'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        $method = $_POST['payment_method'] ?? 'cash';
        $reference = trim($_POST['reference_number'] ?? '');
        $receivedFrom = trim($_POST['received_from'] ?? '');

        if ($categoryId <= 0 || $amount <= 0 || $desc === '') {
            flash('error', 'Category, amount and description are required (amount must be > 0).');
        } else {
            $next = (int)$conn->query("SELECT COALESCE(MAX(CAST(SUBSTRING(income_code, 5) AS UNSIGNED)), 0) + 1 FROM income")->fetch_row()[0];
            $code = 'INC-' . str_pad($next, 6, '0', STR_PAD_LEFT);
            $status = in_array($_SESSION['role'] ?? '', ['admin', 'manager'], true) ? 'verified' : 'pending';
            $stmt = $conn->prepare(
                "INSERT INTO income (income_code, category_id, income_date, amount, description, payment_method, reference_number, received_from, status, created_by" .
                ($status === 'verified' ? ", verified_by, verified_at" : '') . ")
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?" . ($status === 'verified' ? ", ?, NOW()" : '') . ")"
            );
            if ($status === 'verified') {
                $uid = currentUserId();
                $stmt->bind_param('sisdsssssii', $code, $categoryId, $date, $amount, $desc, $method, $reference, $receivedFrom, $status, $uid, $uid);
            } else {
                $uid = currentUserId();
                $stmt->bind_param('sisdsssssi', $code, $categoryId, $date, $amount, $desc, $method, $reference, $receivedFrom, $status, $uid);
            }
            $stmt->execute();
            logAudit(currentUserId(), 'INCOME_CREATE', 'income', $conn->insert_id, null, json_encode(['code' => $code, 'amount' => $amount]));
            flash('success', "Income $code recorded (" . ($status === 'verified' ? 'auto-verified' : 'awaiting verification') . ').');
        }
    } elseif ($mode === 'verify') {
        $id = (int)$_POST['income_id'];
        $stmt = $conn->prepare("UPDATE income SET status = 'verified', verified_by = ?, verified_at = NOW() WHERE income_id = ? AND status = 'pending'");
        $uid = currentUserId();
        $stmt->bind_param('ii', $uid, $id);
        $stmt->execute();
        if ($conn->affected_rows > 0) {
            logAudit(currentUserId(), 'INCOME_VERIFY', 'income', $id);
            flash('success', 'Income verified.');
        } else {
            flash('warning', 'Nothing to verify.');
        }
    } elseif ($mode === 'reconcile') {
        $id = (int)$_POST['income_id'];
        $stmt = $conn->prepare("UPDATE income SET status = 'reconciled' WHERE income_id = ? AND status = 'verified'");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        if ($conn->affected_rows > 0) {
            logAudit(currentUserId(), 'INCOME_RECONCILE', 'income', $id);
            flash('success', 'Income reconciled.');
        } else {
            flash('warning', 'Only verified income can be reconciled.');
        }
    } elseif ($mode === 'reject') {
        $id = (int)$_POST['income_id'];
        $stmt = $conn->prepare("UPDATE income SET status = 'pending', verified_by = NULL, verified_at = NULL WHERE income_id = ? AND status = 'verified'");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        logAudit(currentUserId(), 'INCOME_UNVERIFY', 'income', $id);
        flash('success', 'Verification reversed.');
    }
    redirect('income.php');
}

$fdate = $_GET['date'] ?? date('Y-m');
$month = substr($fdate, 0, 7);
$statusFilter = $_GET['status'] ?? 'all';
$where = "YEAR(i.income_date) = " . (int)substr($month, 0, 4) . " AND MONTH(i.income_date) = " . (int)substr($month, 5, 2);
if ($statusFilter !== 'all') {
    $where .= " AND i.status = '" . $conn->real_escape_string($statusFilter) . "'";
}

$rows = $conn->query(
    "SELECT i.*, ic.category_name,
            u.first_name AS v_first, u.last_name AS v_last
     FROM income i
     JOIN income_categories ic ON ic.category_id = i.category_id
     LEFT JOIN users u ON u.user_id = i.verified_by
     WHERE $where ORDER BY i.income_date DESC, i.income_id DESC"
)->fetch_all(MYSQLI_ASSOC);

$catOptions = $conn->query("SELECT * FROM income_categories WHERE is_active = 1 ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);
$monthTotal = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM income i WHERE $where AND i.status IN ('verified','reconciled')")->fetch_row()[0];
$pendingTotal = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM income i WHERE $where AND i.status = 'pending'")->fetch_row()[0];

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Income</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="income-categories.php">Categories</a></li>
                <li class="breadcrumb-item active">Income</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal"><i class="fa-solid fa-plus me-1"></i>Record Income</button>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6"><div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-sack-dollar"></i></div><div><span class="stat-label">Verified This Month</span><span class="stat-value"><?php echo Helpers::money($monthTotal); ?></span><small class="stat-sub"><?php echo date('F Y', strtotime($month . '-01')); ?></small></div></div></div>
    <div class="col-md-6"><div class="stat-card"><div class="stat-icon amber"><i class="fa-solid fa-hourglass-half"></i></div><div><span class="stat-label">Awaiting Verification</span><span class="stat-value"><?php echo Helpers::money($pendingTotal); ?></span><small class="stat-sub">pending entries this month</small></div></div></div>
</div>

<div class="card table-card">
    <div class="card-body">
        <form method="get" action="income.php" class="row g-2 align-items-end mb-3">
            <div class="col-md-3"><label class="form-label">Month</label><input type="month" class="form-control" name="date" value="<?php echo $month; ?>"></div>
            <div class="col-md-3"><label class="form-label">Status</label>
                <select class="form-select" name="status">
                    <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All</option>
                    <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="verified" <?php echo $statusFilter === 'verified' ? 'selected' : ''; ?>>Verified</option>
                    <option value="reconciled" <?php echo $statusFilter === 'reconciled' ? 'selected' : ''; ?>>Reconciled</option>
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-primary w-100" type="submit"><i class="fa-solid fa-filter me-1"></i>Filter</button></div>
        </form>

        <table class="table table-hover" data-datatable>
            <thead>
            <tr><th>Code</th><th>Date</th><th>Category</th><th>Description</th><th>Method</th><th class="text-end">Amount</th><th>Status</th><th>Verified By</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): $canVerify = in_array($_SESSION['role'] ?? '', ['admin', 'manager'], true); ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($r['income_code']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($r['income_date']); ?></td>
                    <td><?php echo Helpers::e($r['category_name']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(mb_strimwidth($r['description'] ?? '', 0, 70, 'Ã¦')); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(ucfirst(str_replace('_', ' ', $r['payment_method']))); ?></td>
                    <td class="text-end fw-semibold text-success"><?php echo Helpers::money($r['amount']); ?></td>
                    <td><span class="badge <?php echo match ($r['status']) { 'verified' => 'badge-green', 'reconciled' => 'badge-blue', default => 'badge-amber' }; ?>"><?php echo Helpers::e(ucfirst($r['status'])); ?></span></td>
                    <td class="cell-sub"><?php echo $r['v_first'] ? Helpers::e($r['v_first'] . ' ' . $r['v_last']) : '—'; ?></td>
                    <td class="text-end">
                        <?php if ($canVerify): ?>
                        <div class="btn-group btn-group-sm" role="group">
                            <?php if ($r['status'] === 'pending'): ?>
                                <form method="post" action="income.php" class="d-inline"><input type="hidden" name="mode" value="verify"><input type="hidden" name="income_id" value="<?php echo (int)$r['income_id']; ?>"><button class="btn btn-success" type="submit" title="Verify"><i class="fa-solid fa-check"></i></button></form>
                            <?php elseif ($r['status'] === 'verified'): ?>
                                <form method="post" action="income.php" class="d-inline"><input type="hidden" name="mode" value="reconcile"><input type="hidden" name="income_id" value="<?php echo (int)$r['income_id']; ?>"><button class="btn btn-light border" type="submit" title="Reconcile"><i class="fa-solid fa-handshake"></i></button></form>
                                <form method="post" action="income.php" class="d-inline" data-confirm="Reverse verification?"><input type="hidden" name="mode" value="reject"><input type="hidden" name="income_id" value="<?php echo (int)$r['income_id']; ?>"><button class="btn btn-danger-outline border" type="submit" title="Reverse verification"><i class="fa-solid fa-rotate-left"></i></button></form>
                            <?php endif; ?>
                        </div>
                        <?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="9" class="table-empty">No income entries for this selection</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
        <form method="post" action="income.php">
            <input type="hidden" name="mode" value="create">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-sack-dollar me-2" style="color:var(--green);"></i>Record Income</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Category</label>
                        <select class="form-select" name="category_id" required>
                            <option value="">SelectÃ¦</option>
                            <?php foreach ($catOptions as $c): ?><option value="<?php echo (int)$c['category_id']; ?>"><?php echo Helpers::e($c['category_name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Amount (<?php echo Helpers::e(SettingsService::currency()); ?>)</label><input type="number" step="0.01" min="0.01" class="form-control" name="amount" required></div>
                    <div class="col-md-6"><label class="form-label">Date</label><input type="date" class="form-control" name="income_date" value="<?php echo date('Y-m-d'); ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Payment Method</label>
                        <select class="form-select" name="payment_method">
                            <option value="cash">Cash</option><option value="bank_transfer">Bank Transfer</option>
                            <option value="mobile_money">Mobile Money</option><option value="cheque">Cheque</option>
                            <option value="loan_repayment">Loan Repayment</option><option value="investment">Investment</option>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Reference Number</label><input class="form-control" name="reference_number"></div>
                    <div class="col-md-6"><label class="form-label">Received From</label><input class="form-control" name="received_from" placeholder="Person / organisation"></div>
                    <div class="col-12"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="2" required></textarea></div>
                    <?php if (!in_array($_SESSION['role'] ?? '', ['admin', 'manager'], true)): ?>
                    <div class="col-12 text-muted small"><i class="fa-solid fa-circle-info me-1"></i>Cashier entries require manager/admin verification.</div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1"></i>Record</button></div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>