<?php
/** Renders loan application rows. Expects $applications (array) and $searchQ (string). */
if (!isset($applications)) $applications = [];
if (!isset($searchQ)) $searchQ = '';
foreach ($applications as $a):
    ?>
    <tr>
        <td>
            <div class="cell-main"><?php echo Helpers::e($a['application_code']); ?></div>
            <div class="cell-sub">Cycle <?php echo (int)$a['loan_cycle']; ?></div>
        </td>
        <td>
            <div class="cell-main"><?php echo Helpers::e(trim(($a['c_first']) . ' ' . ($a['c_middle'] ?? '') . ' ' . ($a['c_last']))); ?></div>
            <div class="cell-sub"><?php echo Helpers::e($a['c_phone']); ?></div>
        </td>
        <td class="cell-sub"><?php echo Helpers::e($a['product_name']); ?></td>
        <td class="fw-semibold"><?php echo Helpers::money($a['amount_requested']); ?></td>
        <td><?php echo (int)$a['term_months']; ?> mo</td>
        <td class="cell-sub"><?php echo Helpers::e(trim(($a['o_first'] ?? '') . ' ' . ($a['o_last'] ?? '')) ?: '—'); ?></td>
        <td class="cell-sub"><?php echo Helpers::dateFmt($a['application_date']); ?></td>
        <td><?php echo Helpers::badge($a['status']); ?></td>
        <td class="text-end">
            <a href="loan-application-details.php?id=<?php echo (int)$a['application_id']; ?>" class="btn btn-sm btn-light border"><i class="fa-solid fa-eye"></i></a>
        </td>
    </tr>
<?php endforeach; ?>
<?php if (!$applications): ?>
    <tr>
        <td colspan="9" class="table-empty">
            <i class="fa-regular fa-folder-open mb-2 d-block" style="font-size:1.8rem;"></i>
            <?php echo $searchQ !== '' ? 'No applications match your search.' : 'No applications found'; ?>
        </td>
    </tr>
<?php endif; ?>