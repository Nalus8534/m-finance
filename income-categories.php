<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager']);

$page_title = 'Income Categories';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'create') {
        $name = trim($_POST['category_name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        if ($name === '') {
            flash('error', 'Category name is required.');
        } else {
            $next = (int)$conn->query("SELECT COALESCE(MAX(CAST(SUBSTRING(category_code, 5) AS UNSIGNED)), 0) + 1 FROM income_categories")->fetch_row()[0];
            $code = 'INC-' . str_pad($next, 3, '0', STR_PAD_LEFT);
            $stmt = $conn->prepare("INSERT INTO income_categories (category_code, category_name, description, is_active, created_by) VALUES (?, ?, ?, 1, ?)");
            $uid = currentUserId();
            $stmt->bind_param('sssi', $code, $name, $desc, $uid);
            $stmt->execute();
            logAudit(currentUserId(), 'INCOME_CATEGORY_CREATE', 'income_categories', $conn->insert_id);
            flash('success', "Category '$name' created ($code).");
        }
    } elseif ($mode === 'update') {
        $id = (int)$_POST['category_id'];
        $name = trim($_POST['category_name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $active = isset($_POST['is_active']) ? 1 : 0;
        if ($id && $name !== '') {
            $stmt = $conn->prepare("UPDATE income_categories SET category_name = ?, description = ?, is_active = ? WHERE category_id = ?");
            $stmt->bind_param('ssii', $name, $desc, $active, $id);
            $stmt->execute();
            logAudit(currentUserId(), 'INCOME_CATEGORY_UPDATE', 'income_categories', $id);
            flash('success', 'Category updated.');
        }
    } elseif ($mode === 'delete') {
        $id = (int)$_POST['category_id'];
        $used = (int)$conn->query("SELECT COUNT(*) FROM income WHERE category_id = $id")->fetch_row()[0];
        if ($used > 0) {
            flash('error', 'Category is in use — cannot be deleted.');
        } else {
            $conn->query("DELETE FROM income_categories WHERE category_id = $id");
            logAudit(currentUserId(), 'INCOME_CATEGORY_DELETE', 'income_categories', $id);
            flash('success', 'Category deleted.');
        }
    }
    redirect('income-categories.php');
}

$categories = $conn->query(
    "SELECT ic.*, (SELECT COUNT(*) FROM income i WHERE i.category_id = ic.category_id) AS used_count,
            (SELECT COALESCE(SUM(i.amount),0) FROM income i WHERE i.category_id = ic.category_id AND i.status IN ('verified','reconciled')) AS total_booked
     FROM income_categories ic ORDER BY ic.category_code"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Income Categories</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="income.php">Income</a></li>
                <li class="breadcrumb-item active">Income Categories</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal"><i class="fa-solid fa-plus me-1"></i>New Category</button>
</div>

<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover" data-datatable>
            <thead>
            <tr><th>Code</th><th>Name</th><th>Description</th><th class="text-end">Booked</th><th class="text-end">Used</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
                <tr>
                    <td class="cell-main"><?php echo Helpers::e($c['category_code']); ?></td>
                    <td class="fw-semibold"><?php echo Helpers::e($c['category_name']); ?></td>
                    <td class="cell-sub"><?php echo Helpers::e(mb_strimwidth($c['description'] ?? '', 0, 70, 'Ã¦')); ?></td>
                    <td class="text-end fw-semibold"><?php echo Helpers::money($c['total_booked']); ?></td>
                    <td class="text-end cell-sub"><?php echo (int)$c['used_count']; ?></td>
                    <td><span class="badge <?php echo (int)$c['is_active'] === 1 ? 'badge-green' : 'badge-grey'; ?>"><?php echo (int)$c['is_active'] === 1 ? 'Active' : 'Inactive'; ?></span></td>
                    <td class="text-end">
                        <div class="btn-group btn-group-sm" role="group">
                            <button class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editModal<?php echo (int)$c['category_id']; ?>"><i class="fa-solid fa-pen"></i></button>
                            <form method="post" action="income-categories.php" class="d-inline" data-confirm="Delete category <?php echo Helpers::e($c['category_name']); ?>? This cannot be undone.">
                                <input type="hidden" name="mode" value="delete">
                                <input type="hidden" name="category_id" value="<?php echo (int)$c['category_id']; ?>">
                                <button class="btn btn-danger-outline border" type="submit" <?php echo (int)$c['used_count'] > 0 ? 'disabled title="In use"' : ''; ?>><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>

                <div class="modal fade" id="editModal<?php echo (int)$c['category_id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                        <form method="post" action="income-categories.php">
                            <input type="hidden" name="mode" value="update">
                            <input type="hidden" name="category_id" value="<?php echo (int)$c['category_id']; ?>">
                            <div class="modal-header"><h5 class="modal-title">Edit — <?php echo Helpers::e($c['category_code']); ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="mb-3"><label class="form-label">Category Name</label><input class="form-control" name="category_name" value="<?php echo Helpers::e($c['category_name']); ?>" required></div>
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
        <form method="post" action="income-categories.php">
            <input type="hidden" name="mode" value="create">
            <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-tag me-2" style="color:var(--accent-600);"></i>New Income Category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Category Name</label><input class="form-control" name="category_name" placeholder="e.g. Loan Processing Fees" required></div>
                <div class="mb-3"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1"></i>Create</button></div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>