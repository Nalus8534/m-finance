<?php
/** Renders loans table rows. Expects $loans (array). */
if (!isset($loans)) $loans = [];
foreach ($loans as $l):
    $outstanding = LoanService::outstanding((int)$l['loan_id']);
    $paid = (float)$l['total_amount_payable'] - $outstanding;
    ?>
    <tr>
        <td>
            <div class="cell-main"><?php echo Helpers::e($l['loan_code']); ?></div>
            <div class="cell-sub"><?php echo Helpers::dateFmt($l['start_date']); ?></div>
        </td>
        <td>
            <div class="cell-main"><?php echo Helpers::e(trim(($l['c_first']) . ' ' . ($l['c_middle'] ?? '') . ' ' . ($l['c_last']))); ?></div>
            <div class="cell-sub"><?php echo Helpers::e($l['phone_number']); ?></div>
        </td>
        <td class="cell-sub"><?php echo Helpers::e($l['product_name'] ?: '—'); ?></td>
        <td class="text-end fw-semibold"><?php echo Helpers::money($l['principal_amount']); ?></td>
        <td class="text-end"><?php echo Helpers::money($l['total_interest']); ?></td>
        <td class="text-end"><?php echo Helpers::money($l['total_amount_payable']); ?></td>
        <td class="text-end <?php echo $outstanding > 0 ? 'text-danger fw-semibold' : ''; ?>"><?php echo Helpers::money($outstanding); ?></td>
        <td><?php echo (int)$l['term_months']; ?> mo</td>
        <td class="cell-sub"><?php echo Helpers::dateFmt($l['end_date']); ?></td>
        <td><?php echo Helpers::badge($l['status']); ?></td>
        <td class="text-end">
            <div class="btn-group btn-group-sm" role="group">
                <a href="loan-details.php?id=<?php echo (int)$l['loan_id']; ?>" class="btn btn-light border" title="View loan"><i class="fa-solid fa-eye"></i></a>
                <a href="repayment-schedule.php?loan_id=<?php echo (int)$l['loan_id']; ?>" class="btn btn-light border" title="Repayment schedule"><i class="fa-solid fa-table-list"></i></a>
                <?php if ($l['status'] === 'active'): ?>
                    <a href="collections.php?loan_id=<?php echo (int)$l['loan_id']; ?>" class="btn btn-light border text-teal" title="Record payment"><i class="fa-solid fa-money-bill-transfer"></i></a>
                <?php endif; ?>
                <a href="receipt-lookup.php?code=<?php echo Helpers::e(urlencode($l['loan_code'])); ?>" class="btn btn-light border" title="Receipts"><i class="fa-solid fa-receipt"></i></a>
            </div>
        </td>
    </tr>
<?php endforeach; ?>
<?php if (!$loans): ?>
    <tr>
        <td colspan="11" class="table-empty">
            <i class="fa-regular fa-folder-open mb-2 d-block" style="font-size:1.8rem;"></i>
            No loans match your filters.
        </td>
    </tr>
<?php endif; ?>