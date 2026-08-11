<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager']);

$page_title = 'Loan Analysis';

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare(
    "SELECT a.*, c.first_name AS c_first, c.middle_name AS c_middle, c.last_name AS c_last, c.phone_number,
            c.business_name, c.business_activity, c.business_location, c.monthly_income,
            p.product_name, p.interest_rate AS product_rate, p.processing_fee_type, p.processing_fee_value,
            p.insurance_fee_type, p.insurance_fee_value, p.penalty_rate, p.repayment_frequency,
            p.interest_method AS interest_method,
            u.first_name AS o_first, u.last_name AS o_last
     FROM loan_applications a
     JOIN customers c ON c.customer_id = a.customer_id
     JOIN loan_products p ON p.product_id = a.product_id
     LEFT JOIN users u ON u.user_id = a.loan_officer_id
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
$risks  = $conn->query("SELECT * FROM risk_analysis WHERE application_id = $id ORDER BY risk_id DESC")->fetch_all(MYSQLI_ASSOC);
$votes  = $conn->query("SELECT * FROM credit_committee WHERE application_id = $id ORDER BY committee_id DESC")->fetch_all(MYSQLI_ASSOC);
$gtrs   = $conn->query("SELECT * FROM application_guarantors WHERE application_id = $id ORDER BY guarantor_id DESC")->fetch_all(MYSQLI_ASSOC);
$refs   = $conn->query("SELECT * FROM application_references WHERE application_id = $id ORDER BY reference_id DESC")->fetch_all(MYSQLI_ASSOC);

/* —— POST handlers ————————————————————————————————————————————— */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_financials') {
        $ta = (float)($_POST['cash'] ?? 0) + (float)($_POST['receivables'] ?? 0) + (float)($_POST['inventory'] ?? 0)
            + (float)($_POST['equipment'] ?? 0) + (float)($_POST['other_fixed_assets'] ?? 0);
        $liab = (float)($_POST['payables'] ?? 0) + (float)($_POST['existing_loans'] ?? 0);
        $equity = $ta - $liab;

        $stmt = $conn->prepare(
            "INSERT INTO balance_sheet (application_id, cash, receivables, inventory, equipment, other_fixed_assets,
                payables, existing_loans, total_assets, equity, total_liabilities_equity)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                cash=VALUES(cash), receivables=VALUES(receivables), inventory=VALUES(inventory),
                equipment=VALUES(equipment), other_fixed_assets=VALUES(other_fixed_assets),
                payables=VALUES(payables), existing_loans=VALUES(existing_loans),
                total_assets=VALUES(total_assets), equity=VALUES(equity), total_liabilities_equity=VALUES(total_liabilities_equity)"
        );
        // NOTE: relies on unique constraint — add index if not present
        // Use explicit delete+insert to be safe:
        $del = $conn->prepare("DELETE FROM balance_sheet WHERE application_id = ?");
        $del->bind_param('i', $id);
        $del->execute();
        $bCash = (float)($_POST['cash'] ?? 0);
        $bReceivables = (float)($_POST['receivables'] ?? 0);
        $bInventory = (float)($_POST['inventory'] ?? 0);
        $bEquipment = (float)($_POST['equipment'] ?? 0);
        $bOther = (float)($_POST['other_fixed_assets'] ?? 0);
        $bPayables = (float)($_POST['payables'] ?? 0);
        $bLoans = (float)($_POST['existing_loans'] ?? 0);
        $stmt->bind_param('idddddddddd', $id, $bCash, $bReceivables, $bInventory,
            $bEquipment, $bOther,
            $bPayables, $bLoans,
            $ta, $equity, $ta);
        $stmt->execute();

        $gross = (float)$_POST['sales_revenue'] + (float)$_POST['other_income'];
        $operating = $gross - (float)$_POST['purchases_cogs'] - (float)$_POST['business_expenses'] - (float)$_POST['existing_debt'];
        $disposable = $operating - (float)$_POST['home_expenses'];

        $del = $conn->prepare("DELETE FROM cash_flow_analysis WHERE application_id = ?");
        $del->bind_param('i', $id);
        $del->execute();
        $stmt = $conn->prepare(
            "INSERT INTO cash_flow_analysis (application_id, sales_revenue, purchases_cogs, business_expenses,
                existing_debt, home_expenses, other_income, gross_cash_flow, operating_net, disposable_income, repayment_capacity)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $cSales = (float)($_POST['sales_revenue'] ?? 0);
        $cPurchases = (float)($_POST['purchases_cogs'] ?? 0);
        $cBusiness = (float)($_POST['business_expenses'] ?? 0);
        $cDebt = (float)($_POST['existing_debt'] ?? 0);
        $cHome = (float)($_POST['home_expenses'] ?? 0);
        $cOther = (float)($_POST['other_income'] ?? 0);
        $stmt->bind_param('idddddddddd', $id, $cSales, $cPurchases,
            $cBusiness, $cDebt,
            $cHome, $cOther,
            $gross, $operating, $disposable, $disposable);
        $stmt->execute();

        $collateralTotal = (float)$_POST['business_equipment'] + (float)$_POST['home_equipment']
            + (float)$_POST['vehicle'] + (float)$_POST['real_estate'] + (float)$_POST['others'];
        $coverage = (float)$app['amount_requested'] > 0 ? $collateralTotal / (float)$app['amount_requested'] * 100 : 0;

        $del = $conn->prepare("DELETE FROM collateral WHERE application_id = ?");
        $del->bind_param('i', $id);
        $del->execute();
        $stmt = $conn->prepare(
            "INSERT INTO collateral (application_id, collateral_owner, business_equipment, home_equipment,
                vehicle, real_estate, others, total_collateral, collateral_coverage_ratio)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $colOwner = $_POST['collateral_owner'] ?? '';
        $vBusiness = (float)($_POST['business_equipment'] ?? 0);
        $vHome = (float)($_POST['home_equipment'] ?? 0);
        $vVehicle = (float)($_POST['vehicle'] ?? 0);
        $vReal = (float)($_POST['real_estate'] ?? 0);
        $vOthers = (float)($_POST['others'] ?? 0);
        $stmt->bind_param('isddddddd', $id, $colOwner, $vBusiness,
            $vHome, $vVehicle, $vReal,
            $vOthers, $collateralTotal, $coverage);
        $stmt->execute();

        $stmt = $conn->prepare(
            "UPDATE loan_applications SET crb_name = ?, crb_score = ?, crb_check_date = ?, crb_remarks = ? WHERE application_id = ?"
        );
        $crbName = $_POST['crb_name'] ?? '';
        $crbScore = $_POST['crb_score'] ?? '';
        $crbDate = $_POST['crb_check_date'] ?: null;
        $crbRemarks = $_POST['crb_remarks'] ?? '';
        $stmt->bind_param('ssssi', $crbName, $crbScore, $crbDate,
            $crbRemarks, $id);
        $stmt->execute();

        logAudit(currentUserId(), 'SAVE_ANALYSIS', 'loan_applications', $id);
        flash('success', 'Financial analysis saved.');
        redirect('analytics.php?id=' . $id);
    }

    if ($action === 'mark_analyzed') {
        if ($app['status'] === 'pending' || $app['status'] === 'analyzed') {
            $stmt = $conn->prepare("UPDATE loan_applications SET status = 'analyzed' WHERE application_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            logAudit(currentUserId(), 'MARK_ANALYZED', 'loan_applications', $id);
            NotificationService::send((int)$app['loan_officer_id'], 'Application analyzed',
                'Application ' . $app['application_code'] . ' is ready for committee/approval.',
                'loan-application-details.php?id=' . $id);
            flash('success', 'Application marked as analyzed.');
        }
        redirect('loan-application-details.php?id=' . $id);
    }

    if ($action === 'add_risk') {
        $stmt = $conn->prepare(
            "INSERT INTO risk_analysis (application_id, risk_description, severity, mitigation_plan) VALUES (?, ?, ?, ?)"
        );
        $riskDesc = $_POST['risk_description'];
        $severity = $_POST['severity'];
        $mitigation = $_POST['mitigation_plan'] ?? '';
        $stmt->bind_param('isss', $id, $riskDesc, $severity, $mitigation);
        $stmt->execute();
        redirect('analytics.php?id=' . $id);
    }

    if ($action === 'delete_risk') {
        $stmt = $conn->prepare("DELETE FROM risk_analysis WHERE risk_id = ? AND application_id = ?");
        $stmt->bind_param('ii', $_POST['risk_id'], $id);
        $stmt->execute();
        redirect('analytics.php?id=' . $id);
    }

    if ($action === 'add_vote') {
        $stmt = $conn->prepare(
            "INSERT INTO credit_committee (application_id, member_name, vote, position) VALUES (?, ?, ?, ?)"
        );
        $member = $_POST['member_name'];
        $vote = $_POST['vote'];
        $vPosition = $_POST['position'] ?? '';
        $stmt->bind_param('isss', $id, $member, $vote, $vPosition);
        $stmt->execute();
        redirect('analytics.php?id=' . $id);
    }

    if ($action === 'delete_vote') {
        $stmt = $conn->prepare("DELETE FROM credit_committee WHERE committee_id = ? AND application_id = ?");
        $stmt->bind_param('ii', $_POST['committee_id'], $id);
        $stmt->execute();
        redirect('analytics.php?id=' . $id);
    }

    if ($action === 'add_guarantor') {
        $stmt = $conn->prepare(
            "INSERT INTO application_guarantors (application_id, guarantor_name, relationship, phone_number, id_number, residence_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $gName = $_POST['guarantor_name'];
        $gRelation = $_POST['relationship'] ?? '';
        $gPhone = $_POST['phone_number'] ?? '';
        $gId = $_POST['id_number'] ?? '';
        $gAddress = $_POST['residence_address'] ?? '';
        $stmt->bind_param('isssss', $id, $gName, $gRelation,
            $gPhone, $gId, $gAddress);
        $stmt->execute();
        redirect('analytics.php?id=' . $id);
    }

    if ($action === 'delete_guarantor') {
        $stmt = $conn->prepare("DELETE FROM application_guarantors WHERE guarantor_id = ? AND application_id = ?");
        $stmt->bind_param('ii', $_POST['guarantor_id'], $id);
        $stmt->execute();
        redirect('analytics.php?id=' . $id);
    }

    if ($action === 'add_reference') {
        $stmt = $conn->prepare(
            "INSERT INTO application_references (application_id, reference_name, relationship, phone_number, occupation, residence_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $rName = $_POST['reference_name'];
        $rRelation = $_POST['relationship'] ?? '';
        $rPhone = $_POST['phone_number'] ?? '';
        $rOccupation = $_POST['occupation'] ?? '';
        $rAddress = $_POST['residence_address'] ?? '';
        $stmt->bind_param('isssss', $id, $rName, $rRelation,
            $rPhone, $rOccupation, $rAddress);
        $stmt->execute();
        redirect('analytics.php?id=' . $id);
    }

    if ($action === 'delete_reference') {
        $stmt = $conn->prepare("DELETE FROM application_references WHERE reference_id = ? AND application_id = ?");
        $stmt->bind_param('ii', $_POST['reference_id'], $id);
        $stmt->execute();
        redirect('analytics.php?id=' . $id);
    }
}

// reload analysis (in case this page round-tripped)
$bs     = $conn->query("SELECT * FROM balance_sheet WHERE application_id = $id ORDER BY balance_sheet_id DESC LIMIT 1")->fetch_assoc();
$cf     = $conn->query("SELECT * FROM cash_flow_analysis WHERE application_id = $id ORDER BY cash_flow_id DESC LIMIT 1")->fetch_assoc();
$col    = $conn->query("SELECT * FROM collateral WHERE application_id = $id ORDER BY collateral_id DESC LIMIT 1")->fetch_assoc();
$risks  = $conn->query("SELECT * FROM risk_analysis WHERE application_id = $id ORDER BY risk_id DESC")->fetch_all(MYSQLI_ASSOC);
$votes  = $conn->query("SELECT * FROM credit_committee WHERE application_id = $id ORDER BY committee_id DESC")->fetch_all(MYSQLI_ASSOC);
$gtrs   = $conn->query("SELECT * FROM application_guarantors WHERE application_id = $id ORDER BY guarantor_id DESC")->fetch_all(MYSQLI_ASSOC);
$refs   = $conn->query("SELECT * FROM application_references WHERE application_id = $id ORDER BY reference_id DESC")->fetch_all(MYSQLI_ASSOC);

$installment = LoanCalculator::summary(
    (float)$app['amount_requested'], (float)$app['interest_rate'], (int)$app['term_months'],
    $app['interest_method'] ?? 'declining'
)['installment'];

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Loan Analysis — <?php echo Helpers::e($app['application_code']); ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="customer_analyses.php">Customer Analysis</a></li>
                <li class="breadcrumb-item active"><?php echo Helpers::e($app['application_code']); ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <?php if ($app['status'] === 'pending' || $app['status'] === 'analyzed'): ?>
            <form method="post">
                <input type="hidden" name="action" value="mark_analyzed">
                <button type="submit" class="btn btn-outline-primary"><i class="fa-solid fa-check-double me-1"></i>Mark as Analyzed</button>
            </form>
        <?php endif; ?>
        <a href="loan-application-details.php?id=<?php echo $id; ?>" class="btn btn-light border"><i class="fa-solid fa-eye me-1"></i>Application Details</a>
    </div>
</div>

<!-- Application & customer snapshot -->
<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-file-signature me-2" style="color:var(--accent-600);"></i>Application</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Status</span><span class="v"><?php echo Helpers::badge($app['status']); ?></span></div>
                <div class="kv"><span class="k">Product</span><span class="v"><?php echo Helpers::e($app['product_name']); ?></span></div>
                <div class="kv"><span class="k">Amount Requested</span><span class="v"><?php echo Helpers::money($app['amount_requested']); ?></span></div>
                <div class="kv"><span class="k">Approved Amount</span><span class="v"><?php echo $app['amount_approved'] > 0 ? Helpers::money($app['amount_approved']) : '—'; ?></span></div>
                <div class="kv"><span class="k">Term</span><span class="v"><?php echo (int)$app['term_months']; ?> months</span></div>
                <div class="kv"><span class="k">Interest Rate</span><span class="v"><?php echo rtrim(rtrim(number_format($app['interest_rate'], 2), '0'), '.'); ?>% (<?php echo Helpers::e($app['interest_method']); ?>)</span></div>
                <div class="kv"><span class="k">Est. Installment</span><span class="v"><?php echo Helpers::money($installment); ?></span></div>
                <div class="kv"><span class="k">Loan Cycle</span><span class="v"><?php echo (int)$app['loan_cycle']; ?></span></div>
                <div class="kv"><span class="k">Officer</span><span class="v"><?php echo Helpers::e(trim(($app['o_first'] ?? '') . ' ' . ($app['o_last'] ?? '')) ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Date</span><span class="v"><?php echo Helpers::dateFmt($app['application_date']); ?></span></div>
                <?php if ($app['purpose']): ?><div class="kv"><span class="k">Purpose</span><span class="v"><?php echo Helpers::e($app['purpose']); ?></span></div><?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-user me-2" style="color:var(--accent-600);"></i>Customer Snapshot</h6></div>
            <div class="card-body pt-2">
                <div class="kv"><span class="k">Name</span><span class="v"><?php echo Helpers::e($app['c_first'] . ' ' . ($app['c_middle'] ?? '') . ' ' . $app['c_last']); ?></span></div>
                <div class="kv"><span class="k">Phone</span><span class="v"><?php echo Helpers::e($app['phone_number']); ?></span></div>
                <div class="kv"><span class="k">Monthly Income</span><span class="v"><?php echo Helpers::money($app['monthly_income']); ?></span></div>
                <div class="kv"><span class="k">Business Name</span><span class="v"><?php echo Helpers::e($app['business_name'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Business Activity</span><span class="v"><?php echo Helpers::e($app['business_activity'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Location</span><span class="v"><?php echo Helpers::e($app['business_location'] ?: '—'); ?></span></div>
                <div class="kv"><span class="k">Fees (product)</span><span class="v">
                    Proc <?php echo $app['processing_fee_type'] === 'percentage' ? $app['processing_fee_value'] . '%' : Helpers::money($app['processing_fee_value']); ?> ·
                    Ins <?php echo $app['insurance_fee_type'] === 'percentage' ? $app['insurance_fee_value'] . '%' : Helpers::money($app['insurance_fee_value']); ?>
                </span></div>
            </div>
        </div>
    </div>
</div>

<form method="post">
    <input type="hidden" name="action" value="save_financials">

    <div class="analysis-wizard mb-3" id="analysisWizard">
        <button type="button" class="aw-step active" data-goto="1"><span class="aw-num">1</span> CRB / Credit Check</button>
        <button type="button" class="aw-step" data-goto="2"><span class="aw-num">2</span> Balance Sheet</button>
        <button type="button" class="aw-step" data-goto="3"><span class="aw-num">3</span> Cash Flow</button>
        <button type="button" class="aw-step" data-goto="4"><span class="aw-num">4</span> Collateral</button>
    </div>

<!-- Step: CRB -->
<div class="card mb-3 analysis-card" data-card="1">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-magnifying-glass me-2" style="color:var(--accent-600);"></i>CRB / Credit Check</h6></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Bureau Name</label>
                <input type="text" class="form-control" name="crb_name" value="<?php echo Helpers::e($app['crb_name'] ?? ''); ?>" placeholder="e.g. TCB">
            </div>
            <div class="col-md-2">
                <label class="form-label">Score</label>
                <input type="text" class="form-control" name="crb_score" value="<?php echo Helpers::e($app['crb_score'] ?? ''); ?>" placeholder="e.g. 65">
            </div>
            <div class="col-md-2">
                <label class="form-label">Check Date</label>
                <input type="date" class="form-control" name="crb_check_date" value="<?php echo Helpers::e($app['crb_check_date'] ?? ''); ?>">
            </div>
            <div class="col-md-5">
                <label class="form-label">Remarks</label>
                <input type="text" class="form-control" name="crb_remarks" value="<?php echo Helpers::e($app['crb_remarks'] ?? ''); ?>" placeholder="Clean record / flagged items">
            </div>
        </div>
    </div>
</div>

<!-- Step: Balance Sheet -->
<div class="card mb-3 analysis-card" data-card="2">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-scale-balanced me-2" style="color:var(--accent-600);"></i>Balance Sheet</h6></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label">Cash</label><input type="number" class="form-control" name="cash" step="0.01" min="0" value="<?php echo ($bs['cash'] ?? 0) > 0 ? Helpers::e($bs['cash']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-3"><label class="form-label">Receivables</label><input type="number" class="form-control" name="receivables" step="0.01" min="0" value="<?php echo ($bs['receivables'] ?? 0) > 0 ? Helpers::e($bs['receivables']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-3"><label class="form-label">Inventory</label><input type="number" class="form-control" name="inventory" step="0.01" min="0" value="<?php echo ($bs['inventory'] ?? 0) > 0 ? Helpers::e($bs['inventory']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-3"><label class="form-label">Equipment</label><input type="number" class="form-control" name="equipment" step="0.01" min="0" value="<?php echo ($bs['equipment'] ?? 0) > 0 ? Helpers::e($bs['equipment']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-3"><label class="form-label">Other Fixed Assets</label><input type="number" class="form-control" name="other_fixed_assets" step="0.01" min="0" value="<?php echo ($bs['other_fixed_assets'] ?? 0) > 0 ? Helpers::e($bs['other_fixed_assets']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-3"><label class="form-label">Payables</label><input type="number" class="form-control" name="payables" step="0.01" min="0" value="<?php echo ($bs['payables'] ?? 0) > 0 ? Helpers::e($bs['payables']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-3"><label class="form-label">Existing Loans</label><input type="number" class="form-control" name="existing_loans" step="0.01" min="0" value="<?php echo ($bs['existing_loans'] ?? 0) > 0 ? Helpers::e($bs['existing_loans']) : ''; ?>" placeholder="0.00"></div>
        </div>
        <?php if ($bs): ?>
            <div class="mt-3 d-flex gap-3 flex-wrap">
                <span class="badge badge-teal">Total Assets: <?php echo Helpers::money($bs['total_assets']); ?></span>
                <span class="badge badge-blue">Equity: <?php echo Helpers::money($bs['equity']); ?></span>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Step: Cash Flow -->
<div class="card mb-3 analysis-card" data-card="3">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-water me-2" style="color:var(--accent-600);"></i>Cash Flow Analysis</h6></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Sales / Revenue</label><input type="number" class="form-control" name="sales_revenue" step="0.01" min="0" value="<?php echo ($cf['sales_revenue'] ?? 0) > 0 ? Helpers::e($cf['sales_revenue']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Purchases / COGS</label><input type="number" class="form-control" name="purchases_cogs" step="0.01" min="0" value="<?php echo ($cf['purchases_cogs'] ?? 0) > 0 ? Helpers::e($cf['purchases_cogs']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Business Expenses</label><input type="number" class="form-control" name="business_expenses" step="0.01" min="0" value="<?php echo ($cf['business_expenses'] ?? 0) > 0 ? Helpers::e($cf['business_expenses']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Existing Debt</label><input type="number" class="form-control" name="existing_debt" step="0.01" min="0" value="<?php echo ($cf['existing_debt'] ?? 0) > 0 ? Helpers::e($cf['existing_debt']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Home Expenses</label><input type="number" class="form-control" name="home_expenses" step="0.01" min="0" value="<?php echo ($cf['home_expenses'] ?? 0) > 0 ? Helpers::e($cf['home_expenses']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Other Income</label><input type="number" class="form-control" name="other_income" step="0.01" min="0" value="<?php echo ($cf['other_income'] ?? 0) > 0 ? Helpers::e($cf['other_income']) : ''; ?>" placeholder="0.00"></div>
        </div>
        <?php if ($cf): ?>
            <div class="mt-3 d-flex gap-3 flex-wrap">
                <span class="badge badge-teal">Gross: <?php echo Helpers::money($cf['gross_cash_flow']); ?></span>
                <span class="badge badge-blue">Operating Net: <?php echo Helpers::money($cf['operating_net']); ?></span>
                <span class="badge badge-amber">Disposable: <?php echo Helpers::money($cf['disposable_income']); ?></span>
                <span class="badge badge-green">Capacity: <?php echo Helpers::money($cf['repayment_capacity']); ?> / installment <?php echo Helpers::money($installment); ?></span>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Step: Collateral -->
<div class="card mb-3 analysis-card" data-card="4">
    <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-building-columns me-2" style="color:var(--accent-600);"></i>Collateral</h6></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Collateral Owner</label><input type="text" class="form-control" name="collateral_owner" value="<?php echo Helpers::e($col['collateral_owner'] ?? ''); ?>" placeholder="e.g. Jane Doe"></div>
            <div class="col-md-4"><label class="form-label">Business Equipment</label><input type="number" class="form-control" name="business_equipment" step="0.01" min="0" value="<?php echo ($col['business_equipment'] ?? 0) > 0 ? Helpers::e($col['business_equipment']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Home Equipment</label><input type="number" class="form-control" name="home_equipment" step="0.01" min="0" value="<?php echo ($col['home_equipment'] ?? 0) > 0 ? Helpers::e($col['home_equipment']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Vehicle</label><input type="number" class="form-control" name="vehicle" step="0.01" min="0" value="<?php echo ($col['vehicle'] ?? 0) > 0 ? Helpers::e($col['vehicle']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Real Estate</label><input type="number" class="form-control" name="real_estate" step="0.01" min="0" value="<?php echo ($col['real_estate'] ?? 0) > 0 ? Helpers::e($col['real_estate']) : ''; ?>" placeholder="0.00"></div>
            <div class="col-md-4"><label class="form-label">Others</label><input type="number" class="form-control" name="others" step="0.01" min="0" value="<?php echo ($col['others'] ?? 0) > 0 ? Helpers::e($col['others']) : ''; ?>" placeholder="0.00"></div>
        </div>
        <?php if ($col): ?>
            <div class="mt-3 d-flex gap-3 flex-wrap">
                <span class="badge badge-teal">Total: <?php echo Helpers::money($col['total_collateral']); ?></span>
                <span class="badge badge-<?php echo $col['collateral_coverage_ratio'] >= 100 ? 'green' : 'amber'; ?>">Coverage: <?php echo rtrim(rtrim(number_format($col['collateral_coverage_ratio'], 2), '0'), '.'); ?>%</span>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="d-flex justify-content-between align-items-center mb-4">
    <button type="button" class="btn btn-light border aw-prev d-none"><i class="fa-solid fa-arrow-left me-1"></i>Back</button>
    <div>
        <span class="text-muted small aw-hint me-3">Step <span class="aw-cur">1</span> of 4</span>
        <button type="button" class="btn btn-outline-primary aw-next"><i class="fa-solid fa-arrow-right me-1"></i>Next</button>
        <button type="submit" class="btn btn-primary px-4 aw-save d-none"><i class="fa-solid fa-floppy-disk me-1"></i>Save Financial Analysis</button>
    </div>
</div>
</form>

<!-- Risks -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="card-title"><i class="fa-solid fa-triangle-exclamation me-2" style="color:var(--accent-600);"></i>Risks</h6>
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#riskModal"><i class="fa-solid fa-plus me-1"></i>Add Risk</button>
    </div>
    <div class="card-body">
        <?php if (!$risks): ?>
            <p class="text-muted mb-0">No risks recorded.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Description</th><th>Severity</th><th>Mitigation</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($risks as $r): ?>
                        <tr>
                            <td><?php echo Helpers::e($r['risk_description']); ?></td>
                            <td><?php echo Helpers::badge($r['severity']); ?></td>
                            <td class="cell-sub"><?php echo Helpers::e($r['mitigation_plan'] ?: '—'); ?></td>
                            <td class="text-end">
                                <form method="post" class="d-inline" data-confirm="Delete risk?">
                                    <input type="hidden" name="action" value="delete_risk">
                                    <input type="hidden" name="risk_id" value="<?php echo (int)$r['risk_id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Committee -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="card-title"><i class="fa-solid fa-people-group me-2" style="color:var(--accent-600);"></i>Credit Committee Votes</h6>
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#voteModal"><i class="fa-solid fa-plus me-1"></i>Record Vote</button>
    </div>
    <div class="card-body">
        <?php if (!$votes): ?>
            <p class="text-muted mb-0">No committee votes recorded.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Member</th><th>Position</th><th>Vote</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($votes as $v): ?>
                        <tr>
                            <td class="cell-main"><?php echo Helpers::e($v['member_name']); ?></td>
                            <td><?php echo Helpers::e($v['position'] ?: '—'); ?></td>
                            <td><?php echo Helpers::badge($v['vote']); ?></td>
                            <td class="text-end">
                                <form method="post" class="d-inline" data-confirm="Delete vote?">
                                    <input type="hidden" name="action" value="delete_vote">
                                    <input type="hidden" name="committee_id" value="<?php echo (int)$v['committee_id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <div class="d-flex gap-3 mt-2">
            <?php
            $for = count(array_filter($votes, fn($v) => $v['vote'] === 'for'));
            $against = count($votes) - $for;
            ?>
            <span class="badge badge-green"><i class="fa-solid fa-check me-1"></i>For: <?php echo $for; ?></span>
            <span class="badge badge-red"><i class="fa-solid fa-xmark me-1"></i>Against: <?php echo $against; ?></span>
        </div>
    </div>
</div>

<!-- Guarantors & references -->
<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="card-title"><i class="fa-solid fa-handshake me-2" style="color:var(--accent-600);"></i>Guarantors</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#guarantorModal"><i class="fa-solid fa-plus me-1"></i></button>
            </div>
            <div class="card-body">
                <?php if (!$gtrs): ?>
                    <p class="text-muted mb-0">None.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Name</th><th>Phone</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($gtrs as $g): ?>
                                <tr>
                                    <td class="cell-main"><?php echo Helpers::e($g['guarantor_name']); ?></td>
                                    <td class="cell-sub"><?php echo Helpers::e($g['phone_number'] ?: '—'); ?></td>
                                    <td class="text-end">
                                        <form method="post" class="d-inline" data-confirm="Remove?">
                                            <input type="hidden" name="action" value="delete_guarantor">
                                            <input type="hidden" name="guarantor_id" value="<?php echo (int)$g['guarantor_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="card-title"><i class="fa-solid fa-user-check me-2" style="color:var(--accent-600);"></i>References</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#referenceModal"><i class="fa-solid fa-plus me-1"></i></button>
            </div>
            <div class="card-body">
                <?php if (!$refs): ?>
                    <p class="text-muted mb-0">None.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Name</th><th>Occupation</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($refs as $r): ?>
                                <tr>
                                    <td class="cell-main"><?php echo Helpers::e($r['reference_name']); ?></td>
                                    <td class="cell-sub"><?php echo Helpers::e($r['occupation'] ?: '—'); ?></td>
                                    <td class="text-end">
                                        <form method="post" class="d-inline" data-confirm="Remove?">
                                            <input type="hidden" name="action" value="delete_reference">
                                            <input type="hidden" name="reference_id" value="<?php echo (int)$r['reference_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-light border text-danger"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modals -->
<div class="modal fade" id="riskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post">
            <input type="hidden" name="action" value="add_risk">
            <div class="modal-header"><h5 class="modal-title">Add Risk</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Risk Description <span class="required-star">*</span></label>
                    <textarea class="form-control" name="risk_description" rows="2" required></textarea>
                </div>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label">Severity</label>
                        <select class="form-select" name="severity">
                            <option value="low">Low</option>
                            <option value="medium" selected>Medium</option>
                            <option value="high">High</option>
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label">Mitigation Plan</label>
                        <input type="text" class="form-control" name="mitigation_plan">
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Add Risk</button></div>
        </form>
    </div></div>
</div>

<div class="modal fade" id="voteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post">
            <input type="hidden" name="action" value="add_vote">
            <div class="modal-header"><h5 class="modal-title">Record Committee Vote</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Member Name <span class="required-star">*</span></label>
                    <input type="text" class="form-control" name="member_name" required>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Position</label>
                        <input type="text" class="form-control" name="position" placeholder="e.g. Chairperson">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Vote</label>
                        <select class="form-select" name="vote">
                            <option value="for">For</option>
                            <option value="against">Against</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Record Vote</button></div>
        </form>
    </div></div>
</div>

<div class="modal fade" id="guarantorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post">
            <input type="hidden" name="action" value="add_guarantor">
            <div class="modal-header"><h5 class="modal-title">Add Guarantor</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Full Name <span class="required-star">*</span></label>
                    <input type="text" class="form-control" name="guarantor_name" required>
                </div>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Relationship</label><input type="text" class="form-control" name="relationship"></div>
                    <div class="col-md-6"><label class="form-label">Phone</label><input type="text" class="form-control" name="phone_number"></div>
                    <div class="col-md-6"><label class="form-label">ID Number</label><input type="text" class="form-control" name="id_number"></div>
                    <div class="col-md-6"><label class="form-label">Residence</label><input type="text" class="form-control" name="residence_address"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Add</button></div>
        </form>
    </div></div>
</div>

<div class="modal fade" id="referenceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form method="post">
            <input type="hidden" name="action" value="add_reference">
            <div class="modal-header"><h5 class="modal-title">Add Reference</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Full Name <span class="required-star">*</span></label>
                    <input type="text" class="form-control" name="reference_name" required>
                </div>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Relationship</label><input type="text" class="form-control" name="relationship"></div>
                    <div class="col-md-6"><label class="form-label">Phone</label><input type="text" class="form-control" name="phone_number"></div>
                    <div class="col-md-6"><label class="form-label">Occupation</label><input type="text" class="form-control" name="occupation"></div>
                    <div class="col-md-6"><label class="form-label">Residence</label><input type="text" class="form-control" name="residence_address"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Add</button></div>
        </form>
    </div></div>
</div>

<script>
(function () {
    var cards = document.querySelectorAll('.analysis-card');
    var steps = document.querySelectorAll('#analysisWizard .aw-step');
    var cur = 0;
    function show(i) {
        cur = i;
        cards.forEach(function (c, k) { c.classList.toggle('d-none', k !== i); });
        steps.forEach(function (b, k) { b.classList.toggle('active', k === i); });
        document.querySelector('.aw-prev').classList.toggle('d-none', i === 0);
        document.querySelector('.aw-next').classList.toggle('d-none', i === cards.length - 1);
        document.querySelector('.aw-save').classList.toggle('d-none', i !== cards.length - 1);
        document.querySelector('.aw-cur').textContent = i + 1;
    }
    steps.forEach(function (b, k) { b.addEventListener('click', function () { show(k); }); });
    document.querySelector('.aw-prev').addEventListener('click', function () { if (cur > 0) show(cur - 1); });
    document.querySelector('.aw-next').addEventListener('click', function () { if (cur < cards.length - 1) show(cur + 1); });
    show(0);
})();
</script>

<?php include 'includes/footer.php'; ?>