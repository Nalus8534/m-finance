<?php
/** Renders calculator results (stat cards + fees + schedule). Expects $result. */
if (!isset($result) || !$result) return;
$summary = $result['summary'];
$schedule = $result['schedule'];
$fees = $result['fees'] ?? null;
?>
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-label">Payable / Installment</div>
            <div class="stat-value"><?php echo Helpers::money($summary['installment']); ?></div>
            <div class="stat-sub"><?php echo (int)$summary['installments']; ?> installments</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-label">Total Interest</div>
            <div class="stat-value"><?php echo Helpers::money($summary['total_interest']); ?></div>
            <div class="stat-sub"><?php echo Helpers::e(ucfirst($method)); ?> method</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-label">Total Payable</div>
            <div class="stat-value"><?php echo Helpers::money($summary['total_payable']); ?></div>
            <div class="stat-sub"><?php echo Helpers::e(SettingsService::currency()); ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-label">Frequency</div>
            <div class="stat-value" style="font-size:1.1rem;padding-top:4px;"><?php echo Helpers::e(ucfirst($frequency)); ?></div>
            <div class="stat-sub"><?php echo (int)$summary['installments']; ?> payments</div>
        </div>
    </div>
</div>

<?php if ($fees): ?>
<div class="card table-card mb-3">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <div class="fee-row">
                    <span class="fee-label">Processing Fee</span>
                    <span class="fee-value"><?php echo Helpers::money($fees['processing']); ?></span>
                    <span class="fee-sub"><?php echo Helpers::e(ucfirst($fees['processing_type'])); ?> (<?php echo $fees['processing_type'] === 'percentage' ? $fees['processing_val'] . '%' : Helpers::money($fees['processing_val']); ?>)</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="fee-row">
                    <span class="fee-label">Insurance Fee</span>
                    <span class="fee-value"><?php echo Helpers::money($fees['insurance']); ?></span>
                    <span class="fee-sub"><?php echo Helpers::e(ucfirst($fees['insurance_type'])); ?> (<?php echo $fees['insurance_type'] === 'percentage' ? $fees['insurance_val'] . '%' : Helpers::money($fees['insurance_val']); ?>)</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="fee-row">
                    <span class="fee-label">Total Fees</span>
                    <span class="fee-value"><?php echo Helpers::money($fees['total']); ?></span>
                    <span class="fee-sub">processing + insurance</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="fee-row fee-row-accent">
                    <span class="fee-label">Net Disbursed</span>
                    <span class="fee-value"><?php echo Helpers::money($fees['net_disbursed']); ?></span>
                    <span class="fee-sub">principal minus fees</span>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card table-card">
    <div class="card-body">
        <table class="table table-hover calc-schedule">
            <thead>
            <tr>
                <th>#</th>
                <th>Due Date</th>
                <th class="text-end">Principal</th>
                <th class="text-end">Interest</th>
                <th class="text-end">Total</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($schedule as $r): ?>
                <tr>
                    <td><?php echo (int)$r['installment_number']; ?></td>
                    <td><?php echo Helpers::dateFmt($r['due_date']); ?></td>
                    <td class="text-end"><?php echo Helpers::money($r['principal_due']); ?></td>
                    <td class="text-end"><?php echo Helpers::money($r['interest_due']); ?></td>
                    <td class="text-end fw-semibold"><?php echo Helpers::money($r['total_due']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>