<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
require_once 'includes/calc-logic.php';
checkRole(['admin', 'loan_officer', 'manager', 'cashier']);

$page_title = 'Loan Calculator';

$products = $conn->query("SELECT product_id, product_name, min_amount, max_amount, interest_rate,
    interest_method, min_term, max_term, term_type, repayment_frequency,
    processing_fee_type, processing_fee_value, insurance_fee_type, insurance_fee_value
    FROM loan_products WHERE is_active = 1 ORDER BY product_name")->fetch_all(MYSQLI_ASSOC);

$principal = (float)($_GET['principal'] ?? 0);
$rate      = (float)($_GET['rate'] ?? 0);
$term      = (int)($_GET['term'] ?? 0);
$method    = $_GET['method'] ?? 'declining';
$frequency = $_GET['frequency'] ?? 'monthly';
$startDate = trim($_GET['start_date'] ?? '') ?: date('Y-m-d');
$processingVal  = (float)($_GET['processing_fee'] ?? 0);
$processingType = in_array($_GET['processing_fee_type'] ?? '', ['fixed', 'percentage'], true) ? $_GET['processing_fee_type'] : 'percentage';
$insuranceVal   = (float)($_GET['insurance_fee'] ?? 0);
$insuranceType  = in_array($_GET['insurance_fee_type'] ?? '', ['fixed', 'percentage'], true) ? $_GET['insurance_fee_type'] : 'percentage';
if (!in_array($method, ['flat', 'declining', 'discount'], true)) $method = 'declining';
if (!in_array($frequency, ['monthly', 'weekly', 'biweekly'], true)) $frequency = 'monthly';

$result = computeLoanPreview($principal, $rate, $term, $method, $frequency, $startDate, $processingVal, $processingType, $insuranceVal, $insuranceType);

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
                <form method="get" action="calculator.php" id="calcForm">
                    <div class="mb-3">
                        <label class="form-label" for="calcProduct">Loan Product</label>
                        <select class="form-select" id="calcProduct" name="product_id">
                            <option value="">— Enter manually —</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?php echo (int)$p['product_id']; ?>"
                                        data-rate="<?php echo $p['interest_rate']; ?>"
                                        data-min="<?php echo $p['min_amount']; ?>"
                                        data-max="<?php echo $p['max_amount']; ?>"
                                        data-minterm="<?php echo $p['min_term']; ?>"
                                        data-maxterm="<?php echo $p['max_term']; ?>"
                                        data-repay="<?php echo Helpers::e($p['repayment_frequency']); ?>"
                                        data-method="<?php echo Helpers::e($p['interest_method']); ?>"
                                        data-pf-type="<?php echo Helpers::e($p['processing_fee_type']); ?>"
                                        data-pf-val="<?php echo $p['processing_fee_value']; ?>"
                                        data-ins-type="<?php echo Helpers::e($p['insurance_fee_type']); ?>"
                                        data-ins-val="<?php echo $p['insurance_fee_value']; ?>">
                                    <?php echo Helpers::e($p['product_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="calc-product-info d-none" id="calcProductInfo">
                            <div class="cpi-range" id="calcProductRange"></div>
                            <div class="cpi-hint">Autofilled from product — you can still edit below.</div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Principal (<?php echo Helpers::e(SettingsService::currency()); ?>)</label>
                        <input type="number" class="form-control" name="principal" id="calcPrincipal" step="0.01" min="0"
                               value="<?php echo $principal ?: ''; ?>" placeholder="e.g. 500000">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Interest Rate (%) — per <span id="ratePeriodLabel">month</span></label>
                        <input type="number" class="form-control" name="rate" id="calcRate" step="0.01" min="0"
                               value="<?php echo $rate ?: ''; ?>" placeholder="e.g. 8">
                        <small class="text-muted" id="rateHint">Rate applies to each selected repayment period</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Term (months)</label>
                        <input type="number" class="form-control" name="term" id="calcTerm" step="1" min="1"
                               value="<?php echo $term ?: ''; ?>" placeholder="e.g. 12">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Interest Method</label>
                        <select class="form-select" name="method" id="calcMethod">
                            <option value="declining" <?php echo $method === 'declining' ? 'selected' : ''; ?>>Declining Balance</option>
                            <option value="flat" <?php echo $method === 'flat' ? 'selected' : ''; ?>>Flat</option>
                            <option value="discount" <?php echo $method === 'discount' ? 'selected' : ''; ?>>Discount (upfront)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Repayment Frequency</label>
                        <select class="form-select" name="frequency" id="calcFrequency">
                            <option value="monthly" <?php echo $frequency === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                            <option value="weekly" <?php echo $frequency === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                            <option value="biweekly" <?php echo $frequency === 'biweekly' ? 'selected' : ''; ?>>Bi-weekly</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" class="form-control" name="start_date" id="calcStart"
                               value="<?php echo Helpers::e($startDate); ?>">
                    </div>
                    <hr>
                    <h6 class="form-section-title">Fees</h6>
                    <div class="row g-2">
                        <div class="col-7">
                            <label class="form-label">Processing Fee</label>
                            <input type="number" class="form-control" name="processing_fee" id="calcPf" step="0.01" min="0"
                                   value="<?php echo $processingVal ?: ''; ?>" placeholder="e.g. 2">
                        </div>
                        <div class="col-5">
                            <label class="form-label">Type</label>
                            <select class="form-select" name="processing_fee_type" id="calcPfType">
                                <option value="percentage" <?php echo $processingType === 'percentage' ? 'selected' : ''; ?>>% of principal</option>
                                <option value="fixed" <?php echo $processingType === 'fixed' ? 'selected' : ''; ?>>Fixed (<?php echo Helpers::e(SettingsService::currency()); ?>)</option>
                            </select>
                        </div>
                        <div class="col-7">
                            <label class="form-label">Insurance Fee</label>
                            <input type="number" class="form-control" name="insurance_fee" id="calcIns" step="0.01" min="0"
                                   value="<?php echo $insuranceVal ?: ''; ?>" placeholder="e.g. 1">
                        </div>
                        <div class="col-5">
                            <label class="form-label">Type</label>
                            <select class="form-select" name="insurance_fee_type" id="calcInsType">
                                <option value="percentage" <?php echo $insuranceType === 'percentage' ? 'selected' : ''; ?>>% of principal</option>
                                <option value="fixed" <?php echo $insuranceType === 'fixed' ? 'selected' : ''; ?>>Fixed (<?php echo Helpers::e(SettingsService::currency()); ?>)</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 mt-3" id="calcBtn"><i class="fa-solid fa-gears me-1"></i>Calculate</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div id="calcResults">
            <?php include 'includes/calculator-results.php'; ?>
            <?php if (!$result): ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="fa-solid fa-calculator mb-3 d-block" style="font-size:2.6rem;color:var(--text-faint);"></i>
                    <h6 class="fw-semibold">Enter loan details to preview repayment terms</h6>
                    <p class="text-muted mb-0" style="font-size:.8rem;">
                        Pick a loan product to autofill its terms, or enter figures manually.
                    </p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('calcForm');
    var results = document.getElementById('calcResults');
    var productSel = document.getElementById('calcProduct');
    var productInfo = document.getElementById('calcProductInfo');
    var productRange = document.getElementById('calcProductRange');
    var btn = document.getElementById('calcBtn');
    var debounceTimer = null;
    var activeRequest = null;
    var cur = '<?php echo Helpers::e(SettingsService::currency()); ?>';
    var ratePeriodLabel = document.getElementById('ratePeriodLabel');

    function money(v) {
        var n = parseFloat(v);
        if (isNaN(n)) return '';
        return n.toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 0});
    }
    function titleCase(s) { return String(s || '').replace(/_/g, ' ').replace(/\b\w/g, function (m) { return m.toUpperCase(); }); }
    function termLabel(t) { return t === 'annually' ? 'year(s)' : 'month(s)'; }
    function feeTxt(type, val) {
        return type === 'percentage' ? val + '%' : cur + ' ' + money(val);
    }

    function applyProduct() {
        var opt = productSel.options[productSel.selectedIndex];
        if (!opt || opt.value === '') {
            productInfo.classList.add('d-none');
            return;
        }
        var d = opt.dataset;
        document.getElementById('calcPrincipal').value = d.max;
        document.getElementById('calcRate').value = d.rate;
        document.getElementById('calcTerm').value = parseFloat(d.maxterm);
        document.getElementById('calcMethod').value = d.method;
        document.getElementById('calcFrequency').value = d.repay;
        document.getElementById('calcPf').value = d.pfVal;
        document.getElementById('calcPfType').value = d.pfType;
        document.getElementById('calcIns').value = d.insVal;
        document.getElementById('calcInsType').value = d.insType;
        productRange.innerHTML =
            '<div class="pr-row"><span>Amount</span><strong>' + cur + ' ' + money(d.min) + ' – ' + money(d.max) + '</strong></div>' +
            '<div class="pr-row"><span>Term</span><strong>' + d.minterm + ' – ' + d.maxterm + ' ' + termLabel(d.termtype) + '</strong></div>' +
            '<div class="pr-row"><span>Rate</span><strong>' + (parseFloat(d.rate) > 0 ? parseFloat(d.rate) + '% / ' + titleCase(d.repay) : 'from product') + '</strong></div>' +
            '<div class="pr-row"><span>Method</span><strong>' + titleCase(d.method) + '</strong></div>' +
            '<div class="pr-row"><span>Processing fee</span><strong>' + feeTxt(d.pfType, d.pfVal) + '</strong></div>' +
            '<div class="pr-row"><span>Insurance fee</span><strong>' + feeTxt(d.insType, d.insVal) + '</strong></div>';
        productInfo.classList.remove('d-none');
        updateRateLabel();
        runCalc(true);
    }

    function updateRateLabel() {
        var f = document.getElementById('calcFrequency').value;
        ratePeriodLabel.textContent = f === 'weekly' ? 'week' : (f === 'biweekly' ? '2 weeks' : 'month');
    }

    function runCalc() {
        if (activeRequest) activeRequest.abort();
        var controller = new AbortController();
        activeRequest = controller;
        var q = new URLSearchParams();
        q.set('principal', document.getElementById('calcPrincipal').value);
        q.set('rate', document.getElementById('calcRate').value);
        q.set('term', document.getElementById('calcTerm').value);
        q.set('method', document.getElementById('calcMethod').value);
        q.set('frequency', document.getElementById('calcFrequency').value);
        q.set('start_date', document.getElementById('calcStart').value);
        q.set('processing_fee', document.getElementById('calcPf').value);
        q.set('processing_fee_type', document.getElementById('calcPfType').value);
        q.set('insurance_fee', document.getElementById('calcIns').value);
        q.set('insurance_fee_type', document.getElementById('calcInsType').value);
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Calculating';

        fetch('ajax/loan-calc.php?' + q.toString(), {signal: controller.signal})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.ok) {
                    if (data.html) {
                        results.innerHTML = data.html;
                    } else {
                        results.innerHTML =
                            '<div class="card"><div class="card-body text-center py-5">' +
                            '<i class="fa-solid fa-calculator mb-3 d-block" style="font-size:2.6rem;color:var(--text-faint);"></i>' +
                            '<h6 class="fw-semibold">Enter loan details to preview repayment terms</h6>' +
                            '<p class="text-muted mb-0" style="font-size:.8rem;">Pick a product to autofill, or enter manually.</p></div></div>';
                    }
                }
            })
            .catch(function (e) {
                if (e.name !== 'AbortError') {
                    results.innerHTML = '<div class="card"><div class="card-body text-center py-5 text-danger">Calculation failed. Please try again.</div></div>';
                }
            })
            .finally(function () {
                if (activeRequest === controller) activeRequest = null;
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-gears me-1"></i>Calculate';
            });
    }

    productSel.addEventListener('change', applyProduct);
    ['calcPrincipal', 'calcRate', 'calcTerm', 'calcStart', 'calcPf', 'calcIns'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(runCalc, 300);
        });
    });
    ['calcMethod', 'calcFrequency', 'calcPfType', 'calcInsType'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', function () {
            if (id === 'calcFrequency') updateRateLabel();
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(runCalc, 300);
        });
    });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(debounceTimer);
        runCalc();
    });

    updateRateLabel();
})();
</script>

<?php include 'includes/footer.php'; ?>