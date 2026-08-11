<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager', 'cashier']);

$page_title = 'Application Details';

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare(
    "SELECT a.*, c.first_name AS c_first, c.middle_name AS c_middle, c.last_name AS c_last, c.phone_number, c.customer_code,
            p.product_name, p.interest_method AS product_method, p.repayment_frequency,
            u.first_name AS o_first, u.last_name AS o_last,
            ap.first_name AS a_first, ap.last_name AS a_last
     FROM loan_applications a
     JOIN customers c ON c.customer_id = a.customer_id
     JOIN loan_products p ON p.product_id = a.product_id
     LEFT JOIN users u ON u.user_id = a.loan_officer_id
     LEFT JOIN users ap ON ap.user_id = a.approved_by
     WHERE a.application_id = ?"
);
$stmt->bind_param('i', $id);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();

if (!$app) {
    flash('error', 'Application not found.');
    redirect('loan-applications.php');
}

$bs     = $conn->query("SELECT * FROM balance_sheet WHERE application_id = $id ORDER BY balance_sheet_id DESC LIMIT 1")->fetch_assoc();
$cf     = $conn->query("SELECT * FROM cash_flow_analysis WHERE application_id = $id ORDER BY cash_flow_id DESC LIMIT 1")->fetch_assoc();
$col    = $conn->query("SELECT * FROM collateral WHERE application_id = $id ORDER BY collateral_id DESC LIMIT 1")->fetch_assoc();
$risks  = $conn->query("SELECT * FROM risk_analysis WHERE application_id = $id ORDER BY risk_id")->fetch_all(MYSQLI_ASSOC);
$votes  = $conn->query("SELECT * FROM credit_committee WHERE application_id = $id ORDER BY committee_id")->fetch_all(MYSQLI_ASSOC);
$audit  = $conn->query("SELECT * FROM audit_log WHERE table_name = 'loan_applications' AND record_id = $id ORDER BY log_id")->fetch_all(MYSQLI_ASSOC);
$loan   = $conn->query("SELECT * FROM loans WHERE application_id = $id ORDER BY loan_id DESC LIMIT 1")->fetch_assoc();

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1"><?php echo Helpers::e($app['application_code']); ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="loan-applications.php">Loan Applications</a></li>
                <li class="breadcrumb-item active"><?php echo Helpers::e($app['application_code']); ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <?php if ($app['status'] === 'pending' || $app['status'] === 'analyzed'): ?>
            <?php if ($app['status'] === 'pending'): ?>
                <a href="analytics.php?id=<?php echo $id; ?>" class="btn btn-outline-primary"><i class="fa-solid fa-magnifying-glass-chart me-1"></i>Analysis Workspace</a>
            <?php endif; ?>
            <?php if (in_array(currentRole(), ['admin', 'manager', 'loan_officer'], true)): ?>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#approveModal" <?php echo $app['status'] !== 'analyzed' ? 'disabled' : ''; ?>>
                    <i class="fa-solid fa-check-double me-1"></i>Approve
                </button>
                <button type="button" class="btn btn-light border text-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">
                    <i class="fa-solid fa-ban me-1"></i>Reject
                </button>
            <?php endif; ?>
        <?php elseif ($app['status'] === 'approved'): ?>
            <?php if (in_array(currentRole(), ['admin', 'cashier'], true)): ?>
                <a href="disburse-loan.php?application_id=<?php echo $id; ?>" class="btn btn-primary">
                    <i class="fa-solid fa-hand-holding-dollar me-1"></i>Disburse Loan
                </a>
            <?php endif; ?>
        <?php elseif ($app['status'] === 'disbursed' && $loan): ?>
            <a href="loan-details.php?id=<?php echo (int)$loan['loan_id']; ?>" class="btn btn-primary">
                <i class="fa-solid fa-eye me-1"></i>View Loan
            </a>
        <?php endif; ?>
        <a href="loan-applications.php" class="btn btn-light border"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
    </div>
</div>

<!-- Summary -->
<div class="row g-3 mb-3">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-file-signature me-2" style="color:var(--accent-600);"></i>Application</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Status</span><span class="v"><?php echo Helpers::badge($app['status']); ?></span></div>
                <div class="kv"><span class="k">Product</span><span class="v"><?php echo Helpers::e($app['product_name']); ?></span></div>
                <div class="kv"><span class="k">Requested</span><span class="v"><?php echo Helpers::money($app['amount_requested']); ?></span></div>
                <div class="kv"><span class="k">Approved</span><span class="v"><?php echo $app['amount_approved'] > 0 ? Helpers::money($app['amount_approved']) : '—'; ?></span></div>
                <div class="kv"><span class="k">Term</span><span class="v"><?php echo (int)$app['term_months']; ?> months</span></div>
                <div class="kv"><span class="k">Rate</span><span class="v"><?php echo rtrim(rtrim(number_format($app['interest_rate'], 2), '0'), '.'); ?>% (<?php echo Helpers::e($app['product_method']); ?>)</span></div>
                <div class="kv"><span class="k">Officer</span><span class="v"><?php echo Helpers::e(trim(($app['o_first'] ?? '') . ' ' . ($app['o_last'] ?? '')) ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Date</span><span class="v"><?php echo Helpers::dateFmt($app['application_date']); ?></span></div>
                <div class="kv"><span class="k">Cycle</span><span class="v"><?php echo (int)$app['loan_cycle']; ?></span></div>
                <?php if ($app['purpose']): ?><div class="kv"><span class="k">Purpose</span><span class="v"><?php echo Helpers::e($app['purpose']); ?></span></div><?php endif; ?>
                <?php if ($app['approved_by']): ?>
                    <div class="kv"><span class="k">Approved By</span><span class="v"><?php echo Helpers::e(trim(($app['a_first'] ?? '') . ' ' . ($app['a_last'] ?? ''))); ?><br><span class="cell-sub"><?php echo Helpers::dateTimeFmt($app['approved_at']); ?></span></span></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-user me-2" style="color:var(--accent-600);"></i>Customer</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Name</span><span class="v"><?php echo Helpers::e($app['c_first'] . ' ' . ($app['c_middle'] ?? '') . ' ' . $app['c_last']); ?></span></div>
                <div class="kv"><span class="k">Code</span><span class="v"><?php echo Helpers::e($app['customer_code']); ?></span></div>
                <div class="kv"><span class="k">Phone</span><span class="v"><?php echo Helpers::e($app['phone_number']); ?></span></div>
                <a href="customer-details.php?id=<?php echo (int)$app['customer_id']; ?>" class="btn btn-sm btn-outline-primary mt-2"><i class="fa-solid fa-user me-1"></i>Full Profile</a>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-magnifying-glass me-2" style="color:var(--accent-600);"></i>CRB Check</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Bureau</span><span class="v"><?php echo Helpers::e($app['crb_name'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Score</span><span class="v"><?php echo Helpers::e($app['crb_score'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Check Date</span><span class="v"><?php echo Helpers::dateFmt($app['crb_check_date']); ?></span></div>
                <div class="kv"><span class="k">Remarks</span><span class="v"><?php echo Helpers::e($app['crb_remarks'] ?: '—'); ?></span></div>
            </div>
        </div>
    </div>
</div>

<!-- Financials -->
<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-scale-balanced me-2" style="color:var(--accent-600);"></i>Balance Sheet</h6></div>
            <div class="card-body pt-2">
                <?php if ($bs): ?>
                    <div class="kv"><span class="k">Cash</span><span class="v"><?php echo Helpers::money($bs['cash']); ?></span></div>
                    <div class="kv"><span class="k">Receivables</span><span class="v"><?php echo Helpers::money($bs['receivables']); ?></span></div>
                    <div class="kv"><span class="k">Inventory</span><span class="v"><?php echo Helpers::money($bs['inventory']); ?></span></div>
                    <div class="kv"><span class="k">Equipment</span><span class="v"><?php echo Helpers::money($bs['equipment']); ?></span></div>
                    <div class="kv"><span class="k">Other Fixed Assets</span><span class="v"><?php echo Helpers::money($bs['other_fixed_assets']); ?></span></div>
                    <div class="kv"><span class="k">Payables</span><span class="v"><?php echo Helpers::money($bs['payables']); ?></span></div>
                    <div class="kv"><span class="k">Existing Loans</span><span class="v"><?php echo Helpers::money($bs['existing_loans']); ?></span></div>
                    <div class="kv"><span class="k">Total Assets</span><span class="v fw-semibold"><?php echo Helpers::money($bs['total_assets']); ?></span></div>
                    <div class="kv"><span class="k">Equity</span><span class="v fw-semibold"><?php echo Helpers::money($bs['equity']); ?></span></div>
                <?php else: ?><p class="text-muted mb-0">Not recorded.</p><?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-water me-2" style="color:var(--accent-600);"></i>Cash Flow</h6></div>
            <div class="card-body pt-2">
                <?php if ($cf): ?>
                    <div class="kv"><span class="k">Sales / Revenue</span><span class="v"><?php echo Helpers::money($cf['sales_revenue']); ?></span></div>
                    <div class="kv"><span class="k">Purchases / COGS</span><span class="v"><?php echo Helpers::money($cf['purchases_cogs']); ?></span></div>
                    <div class="kv"><span class="k">Business Expenses</span><span class="v"><?php echo Helpers::money($cf['business_expenses']); ?></span></div>
                    <div class="kv"><span class="k">Existing Debt</span><span class="v"><?php echo Helpers::money($cf['existing_debt']); ?></span></div>
                    <div class="kv"><span class="k">Home Expenses</span><span class="v"><?php echo Helpers::money($cf['home_expenses']); ?></span></div>
                    <div class="kv"><span class="k">Other Income</span><span class="v"><?php echo Helpers::money($cf['other_income']); ?></span></div>
                    <hr class="my-2">
                    <div class="kv"><span class="k">Gross Cash Flow</span><span class="v fw-semibold"><?php echo Helpers::money($cf['gross_cash_flow']); ?></span></div>
                    <div class="kv"><span class="k">Operating Net</span><span class="v fw-semibold"><?php echo Helpers::money($cf['operating_net']); ?></span></div>
                    <div class="kv"><span class="k">Disposable Income</span><span class="v fw-semibold"><?php echo Helpers::money($cf['disposable_income']); ?></span></div>
                    <div class="kv"><span class="k">Repayment Capacity</span><span class="v fw-semibold"><?php echo Helpers::money($cf['repayment_capacity']); ?></span></div>
                <?php else: ?><p class="text-muted mb-0">Not recorded.</p><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Collateral & committee -->
<div class="row g-3 mb-3">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-building-columns me-2" style="color:var(--accent-600);"></i>Collateral</h6></div>
            <div class="card-body pt-2">
                <?php if ($col): ?>
                    <div class="kv"><span class="k">Owner</span><span class="v"><?php echo Helpers::e($col['collateral_owner'] ?: '—'); ?></span></div>
                    <div class="kv"><span class="k">Business Equipment</span><span class="v"><?php echo Helpers::money($col['business_equipment']); ?></span></div>
                    <div class="kv"><span class="k">Home Equipment</span><span class="v"><?php echo Helpers::money($col['home_equipment']); ?></span></div>
                    <div class="kv"><span class="k">Vehicle</span><span class="v"><?php echo Helpers::money($col['vehicle']); ?></span></div>
                    <div class="kv"><span class="k">Real Estate</span><span class="v"><?php echo Helpers::money($col['real_estate']); ?></span></div>
                    <div class="kv"><span class="k">Others</span><span class="v"><?php echo Helpers::money($col['others']); ?></span></div>
                    <div class="kv"><span class="k">Total</span><span class="v fw-semibold"><?php echo Helpers::money($col['total_collateral']); ?></span></div>
                    <div class="kv"><span class="k">Coverage Ratio</span><span class="v fw-semibold"><?php echo rtrim(rtrim(number_format($col['collateral_coverage_ratio'], 2), '0'), '.'); ?>%</span></div>
                <?php else: ?><p class="text-muted mb-0">Not recorded.</p><?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-people-group me-2" style="color:var(--accent-600);"></i>Committee Votes &amp; Risks</h6></div>
            <div class="card-body pt-2">
                <?php if ($votes): ?>
                    <div class="mb-2">
                        <?php foreach ($votes as $v): ?>
                            <span class="badge badge-<?php echo $v['vote'] === 'for' ? 'green' : 'red'; ?> me-1 mb-1">
                                <?php echo Helpers::e($v['member_name']); ?> (<?php echo Helpers::e($v['position'] ?: 'member'); ?>) — <?php echo Helpers::e($v['vote']); ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><p class="text-muted">No votes recorded.</p><?php endif; ?>
                <?php if ($risks): ?>
                    <?php foreach ($risks as $r): ?>
                        <div class="d-flex align-items-start gap-2 border-bottom py-2">
                            <?php echo Helpers::badge($r['severity']); ?>
                            <div>
                                <div class="cell-main"><?php echo Helpers::e($r['risk_description']); ?></div>
                                <?php if ($r['mitigation_plan']): ?><div class="cell-sub">Mitigation: <?php echo Helpers::e($r['mitigation_plan']); ?></div><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?><p class="text-muted mb-0">No risks recorded.</p><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Timeline -->
<div class="card">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-clock-rotate-left me-2" style="color:var(--accent-600);"></i>History</h6></div>
    <div class="card-body">
        <?php if (!$audit): ?><p class="text-muted mb-0">No activity logged.</p><?php endif; ?>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>When</th><th>Action</th><th>User</th><th>IP</th></tr></thead>
                <tbody>
                <?php foreach ($audit as $e): ?>
                    <tr>
                        <td class="cell-sub"><?php echo Helpers::dateTimeFmt($e['created_at']); ?></td>
                        <td><span class="badge badge-<?php echo in_array($e['action'], ['APPROVE_APPLICATION', 'DISBURSE_LOAN']) ? 'green' : 'blue'; ?>"><?php echo Helpers::e($e['action']); ?></span></td>
                        <td class="cell-sub"><?php echo (int)$e['user_id'] ? 'User#' . (int)$e['user_id'] : '—'; ?></td>
                        <td class="cell-sub"><?php echo Helpers::e($e['ip_address'] ?: '—'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Approve modal -->
<div class="modal fade" id="approveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post" action="approve-application.php">
            <input type="hidden" name="application_id" value="<?php echo $id; ?>">
            <div class="modal-header"><h5 class="modal-title">Approve Application</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Approved Amount (<?php echo Helpers::e(SettingsService::currency()); ?>)</label>
                    <input type="number" class="form-control" name="amount_approved" step="0.01" min="0" value="<?php echo $app['amount_requested']; ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Interest Rate (%)</label>
                    <input type="number" class="form-control" name="interest_rate" step="0.01" min="0" value="<?php echo $app['interest_rate']; ?>" required>
                </div>
                <div class="alert alert-warning mb-0 py-2 px-3" style="font-size:.75rem;">
                    <i class="fa-solid fa-circle-info me-1"></i>Approval makes the application ready for disbursement by a cashier/admin.
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary"><i class="fa-solid fa-check-double me-1"></i>Approve</button></div>
        </form>
    </div></div>
</div>

<!-- Reject modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post" action="reject-application.php" data-confirm="Reject this application?">
            <input type="hidden" name="application_id" value="<?php echo $id; ?>">
            <div class="modal-header"><h5 class="modal-title">Reject Application</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label">Reason (recorded in history)</label>
                <textarea class="form-control" name="reason" rows="3" required placeholder="e.g. Insufficient repayment capacity"></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger"><i class="fa-solid fa-ban me-1"></i>Reject</button></div>
        </form>
    </div></div>
</div>

<?php include 'includes/footer.php'; ?>