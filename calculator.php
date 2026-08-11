<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager', 'cashier']);

$page_title = 'Loan Calculator';

$principal = (float)($_GET['principal'] ?? 0);
$rate      = (float)($_GET['rate'] ?? 0);
$term      = (int)($_GET['term'] ?? 0);
$method    = $_GET['method'] ?? 'declining';
$frequency = $_GET['frequency'] ?? 'monthly';
if (!in_array($method, ['flat', 'declining', 'discount'], true)) $method = 'declining';
if (!in_array($frequency, ['monthly', 'weekly', 'biweekly'], true)) $frequency = 'monthly';

$result = null;
if ($principal > 0 && $rate >= 0 && $term > 0) {
    $result = [
        'summary'  => LoanCalculator::summary($principal, $rate, $term, $method, $frequency),
        'schedule' => LoanCalculator::schedule($principal, $rate, $term, $method, $frequency),
    ];
}

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Loan Calculator</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Loan Calculator</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-calculator me-2" style="color:var(--accent-600);"></i>Inputs</h6></div>
            <div class="card-body">
                <form method="get" action="calculator.php">
                    <div class="mb-3">
                        <label class="form-label">Principal (<?php echo Helpers::e(SettingsService::currency()); ?>)</label>
                        <input type="number" class="form-control" name="principal" step="0.01" min="0"
                               value="<?php echo $principal ?: ''; ?>" placeholder="e.g. 500000">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Annual Interest Rate (%)</label>
                        <input type="number" class="form-control" name="rate" step="0.01" min="0"
                               value="<?php echo $rate ?: ''; ?>" placeholder="e.g. 8">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Term (months)</label>
                        <input type="number" class="form-control" name="term" step="1" min="1"
                               value="<?php echo $term ?: ''; ?>" placeholder="e.g. 12">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Interest Method</label>
                        <select class="form-select" name="method">
                            <option value="declining" <?php echo $method === 'declining' ? 'selected' : ''; ?>>Declining Balance</option>
                            <option value="flat" <?php echo $method === 'flat' ? 'selected' : ''; ?>>Flat</option>
                            <option value="discount" <?php echo $method === 'discount' ? 'selected' : ''; ?>>Discount (upfront)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Repayment Frequency</label>
                        <select class="form-select" name="frequency">
                            <option value="monthly" <?php echo $frequency === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                            <option value="weekly" <?php echo $frequency === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                            <option value="biweekly" <?php echo $frequency === 'biweekly' ? 'selected' : ''; ?>>Bi-weekly</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="fa-solid fa-gears me-1"></i>Calculate</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <?php if ($result): ?>
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-label">Payable / Installment</div>
                        <div class="stat-value"><?php echo Helpers::money($result['summary']['installment']); ?></div>
                        <div class="stat-sub"><?php echo $result['summary']['installments']; ?> installments</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-label">Total Interest</div>
                        <div class="stat-value"><?php echo Helpers::money($result['summary']['total_interest']); ?></div>
                        <div class="stat-sub"><?php echo Helpers::e(ucfirst($method)); ?> method</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-label">Total Payable</div>
                        <div class="stat-value"><?php echo Helpers::money($result['summary']['total_payable']); ?></div>
                        <div class="stat-sub"><?php echo Helpers::e(SettingsService::currency()); ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-label">Frequency</div>
                        <div class="stat-value" style="font-size:1.1rem;padding-top:4px;"><?php echo Helpers::e(ucfirst($frequency)); ?></div>
                        <div class="stat-sub"><?php echo $result['summary']['installments']; ?> payments</div>
                    </div>
                </div>
            </div>

            <div class="card table-card">
                <div class="card-body">
                    <table class="table table-hover" data-datatable>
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
                        <?php foreach ($result['schedule'] as $r): ?>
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
        <?php else: ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="fa-solid fa-calculator mb-3 d-block" style="font-size:2.6rem;color:var(--text-faint);"></i>
                    <h6 class="fw-semibold">Enter loan details to preview repayment terms</h6>
                    <p class="text-muted mb-0" style="font-size:.8rem;">
                        Compare flat, declining-balance and discount methods side by side.
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>