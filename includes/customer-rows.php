<?php
/** Renders customers table rows. Expects $customers (array) and $searchQ (string). */
if (!isset($customers)) $customers = [];
if (!isset($searchQ)) $searchQ = '';
foreach ($customers as $c):
    ?>
    <tr>
        <td>
            <div class="cell-main"><?php echo Helpers::e($c['first_name'] . ' ' . ($c['middle_name'] ?? '') . ' ' . $c['last_name']); ?></div>
            <div class="cell-sub"><?php echo Helpers::e($c['customer_code']); ?></div>
        </td>
        <td>
            <div class="cell-main"><?php echo Helpers::e($c['phone_number']); ?></div>
            <div class="cell-sub"><?php echo Helpers::e($c['email'] ?: '—'); ?></div>
        </td>
        <td>
            <div class="cell-main"><?php echo Helpers::e($c['business_name'] ?: '—'); ?></div>
            <div class="cell-sub"><?php echo Helpers::e($c['business_type'] ?: ''); ?></div>
        </td>
        <td>
            <div class="cell-main"><?php echo Helpers::e($c['id_number']); ?></div>
            <div class="cell-sub"><?php echo Helpers::e(str_replace('_', ' ', $c['id_type'])); ?></div>
        </td>
        <td>
            <span class="badge badge-<?php echo $c['loan_count'] > 0 ? 'teal' : 'gray'; ?>">
                <?php echo (int)$c['loan_count']; ?> loan<?php echo $c['loan_count'] != 1 ? 's' : ''; ?>
            </span>
        </td>
        <td class="cell-sub"><?php echo Helpers::dateFmt($c['created_at']); ?></td>
        <td class="text-end">
            <div class="btn-group btn-group-sm" role="group">
                <a href="customer-details.php?id=<?php echo (int)$c['customer_id']; ?>" class="btn btn-light border" title="View"><i class="fa-solid fa-eye"></i></a>
                <button type="button" class="btn btn-light border" title="Edit"
                        onclick='openEdit(<?php echo json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                    <i class="fa-solid fa-pen"></i>
                </button>
                <button type="button" class="btn btn-light border text-danger" title="Delete"
                        onclick="confirmDelete(<?php echo (int)$c['customer_id']; ?>, '<?php echo Helpers::e(addslashes($c['first_name'] . ' ' . $c['last_name'])); ?>')">
                    <i class="fa-solid fa-trash"></i>
                </button>
            </div>
        </td>
    </tr>
<?php endforeach; ?>
<?php if (!$customers): ?>
    <tr>
        <td colspan="7" class="table-empty">
            <i class="fa-regular fa-folder-open mb-2 d-block" style="font-size:1.8rem;"></i>
            <?php echo $searchQ !== '' ? 'No customers match your search.' : 'No customers registered yet'; ?>
        </td>
    </tr>
<?php endif; ?>