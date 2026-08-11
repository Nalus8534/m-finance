<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager']);

$page_title = 'Expense Categories';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'create') {
        $name = trim($_POST['category_name'] ?? '');
        $budget = (float)($_POST['budget_amount'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        if ($name === '') {
            flash('error', 'Category name is required.');
        } else {
            $next = (int)$conn->query("SELECT COALESCE(MAX(CAST(SUBSTRING(category_code, 5) AS UNSIGNED)), 0) + 1 FROM expense_categories")->fetch_row()[0];
            $code = 'EXP-' . str_pad($next, 3, '0', STR_PAD_LEFT);
            $stmt = $conn->prepare("INSERT INTO expense_categories (category_code, category_name, description, budget_amount, is_active, created_by) VALUES (?, ?, ?, ?, 1, ?)");
            $uid = currentUserId();
            $stmt->bind_param('sssdi', $code, $name, $desc, $budget, $uid);
            $stmt->execute();
            logAudit(currentUserId(), 'EXPENSE_CATEGORY_CREATE', 'expense_categories', $conn->insert_id);
            flash('success', "Category '$name' created ($code).");
        }
    } elseif ($mode === 'update') {
        $id = (int)$_POST['category_id'];
        $name = trim($_POST['category_name'] ?? '');
        $budget = (float)($_POST['budget_amount'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        $active = isset($_POST['is_active']) ? 1 : 0;
        if ($id && $name !== '') {
            $stmt = $conn->prepare("UPDATE expense_categories SET category_name = ?, description = ?, budget_amount = ?, is_active = ? WHERE category_id = ?");
            $stmt->bind_param('ssdii', $name, $desc, $budget, $active, $id);
            $stmt->execute();
            logAudit(currentUserId(), 'EXPENSE_CATEGORY_UPDATE', 'expense_categories', $id);
            flash('success', 'Category updated.');
        }
    } elseif ($mode === 'delete') {
        $id = (int)$_POST['category_id'];
        $used = (int)$conn->query("SELECT COUNT(*) FROM expenses WHERE category_id = $id")->fetch_row()[0];
        if ($used > 0) {
            flash('error', 'Category is in use — cannot be deleted.');
        } else {
            $conn->query("DELETE FROM expense_categories WHERE category_id = $id");
            logAudit(currentUserId(), 'EXPENSE_CATEGORY_DELETE', 'expense_categories', $id);
            flash('success', 'Category deleted.');
        }
    }
    redirect('expense-categories.php');
}

$categories = $conn->query(
    "SELECT ec.*, (SELECT COUNT(*) FROM expenses e WHERE e.category_id = ec.category_id) AS used_count,
            (SELECT COALESCE(SUM(e.amount),0) FROM expenses e WHERE e.category_id = ec.category_id AND e.status IN ('approved','paid')) AS total_spent
     FROM expense_categories ec ORDER BY ec.category_code"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Expense Categories</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="expenses.php">Expenses</a></li>
                <li class="breadcrumb-item active">Expense Categories</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal"><i class="fa-solid fa-plus me-1"></i>New Category</button>
</div>

<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr><th>Code</th><th>Name</th><th>Description</th><th class="text-end">Budget</th><th class="text-end">Spent</th><th class="text-end">Used</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($categories as $c): $spent = (float)$c['total_spent']; $budget = (float)$c['budget_amount']; $used = $budget > 0 ? $spent / $budget * 100 : 0; ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($c['category_code']); ?></td>
                    <td class="fw-semibold"><?php echo Helpers::e($c['category_name']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(mb_strimwidth($c['description'] ?? '', 0, 70, 'Ã¦')); ?></td>
                    <td class="text-end"><?php echo Helpers::money($budget); ?></td>
                    <td class="text-end fw-semibold text-danger"><?php echo Helpers::money($spent); ?></td>
                    <td class="text-end"><?php echo $budget > 0 ? '<span class="badge ' . ($used > 100 ? 'badge-red' : ($used > 80 ? 'badge-amber' : 'badge-green')) . '">' . number_format($used, 0) . '%</span>' : '<span class="text-muted small">—</span>'; ?></td>
                    <td><span class="badge <?php echo (int)$c['is_active'] === 1 ? 'badge-green' : 'badge-grey'; ?>"><?php echo (int)$c['is_active'] === 1 ? 'Active' : 'Inactive'; ?></span></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm" role="group">
                            <button class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editModal<?php echo (int)$c['category_id']; ?>"><i class="fa-solid fa-pen"></i></button>
                            <form method="post" action="expense-categories.php" class="d-inline" data-confirm="Delete category <?php echo Helpers::e($c['category_name']); ?>? This cannot be undone.">
                                <input type="hidden" name="mode" value="delete">
                                <input type="hidden" name="category_id" value="<?php echo (int)$c['category_id']; ?>">
                                <button class="btn btn-danger-outline border" type="submit" <?php echo (int)$c['used_count'] > 0 ? 'disabled title="In use"' : ''; ?>><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>

                <div class="modal fade" id="editModal<?php echo (int)$c['category_id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                        <form method="post" action="expense-categories.php">
                            <input type="hidden" name="mode" value="update">
                            <input type="hidden" name="category_id" value="<?php echo (int)$c['category_id']; ?>">
                            <div class="modal-header"><h5 class="modal-title">Edit — <?php echo Helpers::e($c['category_code']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="mb-3"><label class="form-label">Category Name</label><input class="form-control" name="category_name" value="<?php echo Helpers::e($c['category_name']); ?>" required></div>
                                <div class="mb-3"><label class="form-label">Monthly Budget (<?php echo Helpers::e(SettingsService::currency()); ?>)</label><input type="number" step="0.01" min="0" class="form-control" name="budget_amount" value="<?php echo $budget; ?>"></div>
                                <div class="mb-3"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="2"><?php echo Helpers::e($c['description'] ?? ''); ?></textarea></div>
                                <div class="form-check"><input class="form-check-input" type="checkbox" id="active<?php echo (int)$c['category_id']; ?>" name="is_active" value="1" <?php echo (int)$c['is_active'] === 1 ? 'checked' : ''; ?>><label class="form-check-label" for="active<?php echo (int)$c['category_id']; ?>">Active</label></div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
                        </form>
                    </div></div>
                </div>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post" action="expense-categories.php">
            <input type="hidden" name="mode" value="create">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-receipt me-2" style="color:var(--accent-600);"></i>New Expense Category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Category Name</label><input class="form-control" name="category_name" placeholder="e.g. Office Rent" required></div>
                <div class="mb-3"><label class="form-label">Monthly Budget (<?php echo Helpers::e(SettingsService::currency()); ?>)</label><input type="number" step="0.01" min="0" class="form-control" name="budget_amount" value="0"></div>
                <div class="mb-3"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1"></i>Create</button></div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>