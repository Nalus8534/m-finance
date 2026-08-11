<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager', 'cashier']);

$page_title = 'Expenses';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'create') {
        $categoryId = (int)$_POST['category_id'];
        $date = $_POST['expense_date'] ?? date('Y-m-d');
        $amount = (float)($_POST['amount'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        $method = $_POST['payment_method'] ?? 'cash';
        $reference = trim($_POST['reference_number'] ?? '');
        $paidTo = trim($_POST['paid_to'] ?? '');

        if ($categoryId <= 0 || $amount <= 0 || $desc === '') {
            flash('error', 'Category, amount and description are required (amount must be > 0).');
        } else {
            $next = (int)$conn->query("SELECT COALESCE(MAX(CAST(SUBSTRING(expense_code, 5) AS UNSIGNED)), 0) + 1 FROM expenses")->fetch_row()[0];
            $code = 'EXP-' . str_pad($next, 6, '0', STR_PAD_LEFT);
            $stmt = $conn->prepare(
                "INSERT INTO expenses (expense_code, category_id, expense_date, amount, description, payment_method, reference_number, paid_to, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)"
            );
            $uid = currentUserId();
            $stmt->bind_param('sisdssssi', $code, $categoryId, $date, $amount, $desc, $method, $reference, $paidTo, $uid);
            $stmt->execute();
            logAudit(currentUserId(), 'EXPENSE_CREATE', 'expenses', $conn->insert_id, null, json_encode(['code' => $code, 'amount' => $amount]));
            flash('success', "Expense $code recorded — awaiting approval.");
        }
    } elseif ($mode === 'approve') {
        $id = (int)$_POST['expense_id'];
        $stmt = $conn->prepare("UPDATE expenses SET status = 'approved', approved_by = ?, approved_at = NOW() WHERE expense_id = ? AND status = 'pending'");
        $uid = currentUserId();
        $stmt->bind_param('ii', $uid, $id);
        $stmt->execute();
        if ($conn->affected_rows > 0) {
            logAudit(currentUserId(), 'EXPENSE_APPROVE', 'expenses', $id);
            flash('success', 'Expense approved.');
        } else {
            flash('warning', 'Only pending expenses can be approved.');
        }
    } elseif ($mode === 'mark_paid') {
        $id = (int)$_POST['expense_id'];
        $method = $_POST['payment_method'] ?? 'bank_transfer';
        $reference = trim($_POST['payment_reference'] ?? '');
        $date = $_POST['payment_date'] ?? date('Y-m-d');
        $stmt = $conn->prepare("UPDATE expenses SET status = 'paid', payment_method = ?, reference_number = ?, expense_date = ?, approved_by = COALESCE(approved_by, ?), approved_at = COALESCE(approved_at, NOW()) WHERE expense_id = ? AND status IN ('approved','pending')");
        $uid = currentUserId();
        $stmt->bind_param('sssii', $method, $reference, $date, $uid, $id);
        $stmt->execute();
        if ($conn->affected_rows > 0) {
            logAudit(currentUserId(), 'EXPENSE_PAID', 'expenses', $id);
            flash('success', 'Expense marked as paid.');
        } else {
            flash('warning', 'Only approved expenses can be marked paid.');
        }
    } elseif ($mode === 'reject') {
        $id = (int)$_POST['expense_id'];
        $stmt = $conn->prepare("UPDATE expenses SET status = 'rejected' WHERE expense_id = ? AND status = 'pending'");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        if ($conn->affected_rows > 0) {
            logAudit(currentUserId(), 'EXPENSE_REJECT', 'expenses', $id);
            flash('success', 'Expense rejected.');
        } else {
            flash('warning', 'Only pending expenses can be rejected.');
        }
    }
    redirect('expenses.php');
}

$fdate = $_GET['date'] ?? date('Y-m');
$month = substr($fdate, 0, 7);
$statusFilter = $_GET['status'] ?? 'all';
$where = "YEAR(e.expense_date) = " . (int)substr($month, 0, 4) . " AND MONTH(e.expense_date) = " . (int)substr($month, 5, 2);
if ($statusFilter !== 'all') {
    $where .= " AND e.status = '" . $conn->real_escape_string($statusFilter) . "'";
}

$rows = $conn->query(
    "SELECT e.*, ec.category_name, ec.budget_amount,
            u.first_name AS a_first, u.last_name AS a_last
     FROM expenses e
     JOIN expense_categories ec ON ec.category_id = e.category_id
     LEFT JOIN users u ON u.user_id = e.approved_by
     WHERE $where ORDER BY e.expense_date DESC, e.expense_id DESC"
)->fetch_all(MYSQLI_ASSOC);

$catOptions = $conn->query("SELECT * FROM expense_categories WHERE is_active = 1 ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);
$monthApproved = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM expenses e WHERE $where AND e.status IN ('approved','paid')")->fetch_row()[0];
$pendingTotal = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM expenses e WHERE $where AND e.status = 'pending'")->fetch_row()[0];
$canApprove = in_array($_SESSION['role'] ?? '', ['admin', 'manager'], true);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Expenses</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="expense-categories.php">Categories</a></li>
                <li class="breadcrumb-item active">Expenses</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal"><i class="fa-solid fa-plus me-1"></i>Record Expense</button>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6"><div class="stat-card"><div class="stat-icon red"><i class="fa-solid fa-sack-xmark"></i></div><div><span class="stat-label">Approved/Paid This Month</span><span class="stat-value"><?php echo Helpers::money($monthApproved); ?></span><small class="stat-sub"><?php echo date('F Y', strtotime($month . '-01')); ?></small></div></div></div>
    <div class="col-md-6"><div class="stat-card"><div class="stat-icon amber"><i class="fa-solid fa-hourglass-half"></i></div><div><span class="stat-label">Awaiting Approval</span><span class="stat-value"><?php echo Helpers::money($pendingTotal); ?></span><small class="stat-sub">pending entries this month</small></div></div></div>
</div>

<div class="card table-card">
    <div class="card-body">
        <form method="get" action="expenses.php" class="row g-2 align-items-end mb-3">
            <div class="col-md-3"><label class="form-label">Month</label><input type="month" class="form-control" name="date" value="<?php echo $month; ?>"></div>
            <div class="col-md-3"><label class="form-label">Status</label>
                <select class="form-select" name="status">
                    <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All</option>
                    <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="approved" <?php echo $statusFilter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="paid" <?php echo $statusFilter === 'paid' ? 'selected' : ''; ?>>Paid</option>
                    <option value="rejected" <?php echo $statusFilter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-primary w-100" type="submit"><i class="fa-solid fa-filter me-1"></i>Filter</button></div>
        </form>

        <table class="table table-hover" data-datatable>
            <thead>
            <tr><th>Code</th><th>Date</th><th>Category</th><th>Description</th><th>Paid To</th><th class="text-end">Amount</th><th>Status</th><th>Approved By</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($r['expense_code']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::dateFmt($r['expense_date']); ?></td>
                    <td><?php echo Helpers::e($r['category_name']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(mb_strimwidth($r['description'] ?? '', 0, 70, 'Ã¦')); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e($r['paid_to'] ?? '—'); ?></td>
                    <td class="text-end fw-semibold text-danger"><?php echo Helpers::money($r['amount']); ?></td>
                    <td><span class="badge <?php echo match ($r['status']) { 'approved' => 'badge-blue', 'paid' => 'badge-green', 'rejected' => 'badge-red', default => 'badge-amber' }; ?>"><?php echo Helpers::e(ucfirst($r['status'])); ?></span></td>
                    <td class="cell-sub"><?php echo $r['a_first'] ? Helpers::e($r['a_first'] . ' ' . $r['a_last']) : '—'; ?></td>
                    <td class="text-end">
                        <?php if ($canApprove && $r['status'] === 'pending'): ?>
                        <div class="btn-group btn-group-sm" role="group">
                            <form method="post" action="expenses.php" class="d-inline"><input type="hidden" name="mode" value="approve"><input type="hidden" name="expense_id" value="<?php echo (int)$r['expense_id']; ?>"><button class="btn btn-success" title="Approve"><i class="fa-solid fa-check"></i></button></form>
                            <button class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#payModal<?php echo (int)$r['expense_id']; ?>" title="Approve & mark paid"><i class="fa-solid fa-money-bill-wave"></i></button>
                            <form method="post" action="expenses.php" class="d-inline" data-confirm="Reject this expense?"><input type="hidden" name="mode" value="reject"><input type="hidden" name="expense_id" value="<?php echo (int)$r['expense_id']; ?>"><button class="btn btn-danger-outline border" title="Reject"><i class="fa-solid fa-xmark"></i></button></form>
                        </div>
                        <?php elseif ($r['status'] === 'approved' && $canApprove): ?>
                        <button class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#payModal<?php echo (int)$r['expense_id']; ?>" title="Mark paid"><i class="fa-solid fa-money-bill-wave me-1"></i>Mark Paid</button>
                        <?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                    </td>
                </tr>

                <div class="modal fade" id="payModal<?php echo (int)$r['expense_id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                        <form method="post" action="expenses.php">
                            <input type="hidden" name="mode" value="mark_paid">
                            <input type="hidden" name="expense_id" value="<?php echo (int)$r['expense_id']; ?>">
                            <div class="modal-header"><h5 class="modal-title">Mark Paid — <?php echo Helpers::e($r['expense_code']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="mb-3"><label class="form-label">Payment Date</label><input type="date" class="form-control" name="payment_date" value="<?php echo date('Y-m-d'); ?>"></div>
                                <div class="mb-3"><label class="form-label">Payment Method</label>
                                    <select class="form-select" name="payment_method"><option value="bank_transfer">Bank Transfer</option><option value="cash">Cash</option><option value="mobile_money">Mobile Money</option><option value="cheque">Cheque</option></select>
                                </div>
                                <div class="mb-3"><label class="form-label">Reference</label><input class="form-control" name="payment_reference" placeholder="TXN / cheque number"></div>
                                <div class="alert alert-light border small mb-0"><i class="fa-solid fa-circle-info me-1"></i>Marking as paid will also approve if still pending.</div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Confirm Payment</button></div>
                        </form>
                    </div></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="9" class="table-empty">No expense entries for this selection</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
        <form method="post" action="expenses.php">
            <input type="hidden" name="mode" value="create">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-sack-xmark me-2" style="color:var(--red);"></i>Record Expense</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Category</label>
                        <select class="form-select" name="category_id" required>
                            <option value="">SelectÃ¦</option>
                            <?php foreach ($catOptions as $c): ?><option value="<?php echo (int)$c['category_id']; ?>"><?php echo Helpers::e($c['category_name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Amount (<?php echo Helpers::e(SettingsService::currency()); ?>)</label><input type="number" step="0.01" min="0.01" class="form-control" name="amount" required></div>
                    <div class="col-md-6"><label class="form-label">Date</label><input type="date" class="form-control" name="expense_date" value="<?php echo date('Y-m-d'); ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Payment Method</label>
                        <select class="form-select" name="payment_method"><option value="cash">Cash</option><option value="bank_transfer">Bank Transfer</option><option value="mobile_money">Mobile Money</option><option value="cheque">Cheque</option></select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Reference Number</label><input class="form-control" name="reference_number"></div>
                    <div class="col-md-6"><label class="form-label">Paid To</label><input class="form-control" name="paid_to" placeholder="Supplier / person"></div>
                    <div class="col-12"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="2" required></textarea></div>
                    <?php if (!$canApprove): ?>
                    <div class="col-12 text-muted small"><i class="fa-solid fa-circle-info me-1"></i>Cashier entries require manager/admin approval before payment.</div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1"></i>Record</button></div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>