<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager', 'cashier']);

$page_title = 'Loan Applications';

/* —— create ———————————————————————————————————————————————————— */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $customerId = (int)$_POST['customer_id'];
    $productId  = (int)$_POST['product_id'];

    // loan cycle = previous loans + 1
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM loans WHERE customer_id = ?");
    $stmt->bind_param('i', $customerId);
    $stmt->execute();
    $cycle = (int)$stmt->get_result()->fetch_assoc()['c'] + 1;

    $code = 'APP' . date('YmdHis') . rand(10, 99);
    $stmt = $conn->prepare(
        "INSERT INTO loan_applications (application_code, customer_id, product_id, loan_officer_id,
            amount_requested, purpose, term_months, interest_rate, application_date, loan_cycle)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $officeId = (int)$_POST['loan_officer_id'];
    $amount = (float)$_POST['amount_requested'];
    $term = (int)$_POST['term_months'];
    $rate = (float)$_POST['interest_rate'];
    $purpose = $_POST['purpose'] ?? '';
    $appDate = $_POST['application_date'] ?: date('Y-m-d');
    $stmt->bind_param(
        'siiidssdsi',
        $code, $customerId, $productId, $officeId,
        $amount, $purpose,
        $term, $rate,
        $appDate, $cycle
    );
    $stmt->execute();
    $appId = $conn->insert_id;

    logAudit(currentUserId(), 'CREATE_APPLICATION', 'loan_applications', $appId, null, ['code' => $code]);
    flash('success', 'Loan application ' . $code . ' created. Proceed to analysis.');
    redirect('analytics.php?id=' . $appId);
}

/* —— data —————————————————————————————————————————————————————— */
$statusFilter = $_GET['status'] ?? '';
$searchQ = trim($_GET['q'] ?? '');
$where = "WHERE 1";
$params = [];
$types = '';
if (in_array($statusFilter, ['pending', 'analyzed', 'approved', 'rejected', 'disbursed'], true)) {
    $where .= " AND a.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}
if ($searchQ !== '') {
    $qName = $conn->real_escape_string($searchQ);
    $qDigits = $conn->real_escape_string(preg_replace('/\D/', '', $searchQ));
    $where .= " AND (a.application_code LIKE ? OR c.first_name LIKE ? OR c.middle_name LIKE ? OR c.last_name LIKE ?";
    $params[] = "%$searchQ%";
    $params[] = "%$searchQ%";
    $params[] = "%$searchQ%";
    $params[] = "%$searchQ%";
    $types .= 'ssss';
    if ($qDigits !== '') {
        $where .= " OR REPLACE(c.id_number, '-', '') LIKE ? OR REPLACE(c.phone_number, ' ', '') LIKE ? OR REPLACE(c.alt_phone_number, ' ', '') LIKE ?";
        $params[] = "%$qDigits%";
        $params[] = "%$qDigits%";
        $params[] = "%$qDigits%";
        $types .= 'sss';
    }
    $where .= ')';
}
$customerIdFilter = (int)($_GET['customer_id'] ?? 0);
if ($customerIdFilter > 0) {
    $where .= " AND a.customer_id = ?";
    $params[] = $customerIdFilter;
    $types .= 'i';
}

$sql = "SELECT a.*, c.first_name AS c_first, c.middle_name AS c_middle, c.last_name AS c_last, c.phone_number AS c_phone,
            p.product_name, u.first_name AS o_first, u.last_name AS o_last
        FROM loan_applications a
        JOIN customers c ON c.customer_id = a.customer_id
        JOIN loan_products p ON p.product_id = a.product_id
        LEFT JOIN users u ON u.user_id = a.loan_officer_id
        $where
        ORDER BY a.application_id DESC";

$stmt = $conn->prepare($sql);
if ($types) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$customers = $conn->query("SELECT customer_id, first_name, last_name, phone_number, customer_code FROM customers ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);
$products  = $conn->query("SELECT * FROM loan_products WHERE is_active = 1 ORDER BY product_name")->fetch_all(MYSQLI_ASSOC);
$officers  = $conn->query("SELECT user_id, first_name, last_name FROM users WHERE role IN ('loan_officer','manager','admin') AND is_active = 1 ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);

/* preselect customer for the picker when a customer is pre-filtered (?customer_id=) */
$preselectCustomer = null;
if ($customerIdFilter > 0) {
    $stmt = $conn->prepare("SELECT customer_id, first_name, middle_name, last_name, customer_code, phone_number FROM customers WHERE customer_id = ?");
    $stmt->bind_param('i', $customerIdFilter);
    $stmt->execute();
    $preselectCustomer = $stmt->get_result()->fetch_assoc();
}

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Loan Applications</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Loan Applications</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <select class="form-select form-select-sm" style="width:auto;" id="statusFilter"
                onchange="var q=document.getElementById('searchQ');var sq=q?('&q='+encodeURIComponent(q.value)):'';location.href='loan-applications.php?status='+this.value+sq">
            <option value="">All statuses</option>
            <?php foreach (['pending' => 'Pending', 'analyzed' => 'Analyzed', 'approved' => 'Approved', 'rejected' => 'Rejected', 'disbursed' => 'Disbursed'] as $k => $v): ?>
                <option value="<?php echo $k; ?>" <?php echo $statusFilter === $k ? 'selected' : ''; ?>><?php echo $v; ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#applicationModal" onclick="openCreate()">
            <i class="fa-solid fa-file-circle-plus me-1"></i>New Application
        </button>
    </div>
</div>

<div class="card table-card">
    <div class="card-body">
        <div class="search-bar mb-3">
            <form method="get" action="loan-applications.php" id="searchForm" autocomplete="off">
                <input type="hidden" name="status" value="<?php echo Helpers::e($statusFilter); ?>">
                <div class="search-input-wrap">
                    <i class="fa-solid fa-magnifying-glass search-input-icon"></i>
                    <input type="text" id="searchQ" name="q"
                           value="<?php echo Helpers::e($searchQ); ?>"
                           placeholder="Search by application no., customer, phone or NIDA…"
                           maxlength="50">
                    <button type="button" class="search-clear" id="searchClear" <?php echo $searchQ === '' ? 'hidden' : ''; ?> title="Clear search">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <button class="btn btn-primary" type="submit" id="searchBtn">
                    <i class="fa-solid fa-magnifying-glass me-1"></i>Search
                </button>
                <span class="search-count" id="searchCount"><?php echo count($applications); ?> result<?php echo count($applications) === 1 ? '' : 's'; ?></span>
            </form>
        </div>

        <table class="table table-hover" id="applicationsTable">
            <thead>
            <tr>
                <th>Application</th>
                <th>Customer</th>
                <th>Product</th>
                <th>Amount</th>
                <th>Term</th>
                <th>Officer</th>
                <th>Date</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody id="applicationsTbody">
            <?php include 'includes/application-rows.php'; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create modal -->
<div class="modal fade" id="applicationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" id="applicationForm">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="selected_rate" id="selectedRate">
                <div class="modal-header">
                    <h5 class="modal-title">New Loan Application</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Customer <span class="required-star">*</span></label>
                            <div class="customer-picker">
                                <input type="hidden" name="customer_id" id="app_customer" required>
                                <div class="cp-field">
                                    <i class="fa-solid fa-magnifying-glass cp-icon"></i>
                                    <input type="text" class="form-control" id="cp_input"
                                           placeholder="Type name, customer code or phone…"
                                           autocomplete="off">
                                    <button type="button" class="cp-clear" id="cp_clear" title="Clear" hidden><i class="fa-solid fa-xmark"></i></button>
                                </div>
                                <div class="cp-chip d-none" id="cp_chip">
                                    <span class="cp-chip-text" id="cp_chip_text"></span>
                                    <button type="button" class="cp-chip-x" id="cp_chip_x" title="Remove"><i class="fa-solid fa-xmark"></i></button>
                                </div>
                                <div class="cp-warning d-none" id="cp_warning"></div>
                                <div class="cp-results d-none" id="cp_results"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Product <span class="required-star">*</span></label>
                            <select class="form-select" name="product_id" id="app_product" onchange="onProductChange()" required>
                                <option value="">— Select product —</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?php echo (int)$p['product_id']; ?>"
                                            data-rate="<?php echo $p['interest_rate']; ?>"
                                            data-max="<?php echo $p['max_amount']; ?>"
                                            data-min="<?php echo $p['min_amount']; ?>"
                                            data-minterm="<?php echo $p['min_term']; ?>"
                                            data-maxterm="<?php echo $p['max_term']; ?>"
                                            data-repay="<?php echo Helpers::e($p['repayment_frequency']); ?>"
                                            data-termtype="<?php echo Helpers::e($p['term_type']); ?>"
                                            data-method="<?php echo Helpers::e($p['interest_method']); ?>">
                                        <?php echo Helpers::e($p['product_name']); ?> (<?php echo rtrim(rtrim(number_format($p['interest_rate'], 2), '0'), '.'); ?>%)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="product-ranges d-none" id="productRanges"></div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Amount Requested (<?php echo Helpers::e(SettingsService::currency()); ?>) <span class="required-star">*</span></label>
                            <input type="number" class="form-control" name="amount_requested" id="app_amount" step="0.01" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Term (months) <span class="required-star">*</span></label>
                            <input type="number" class="form-control" name="term_months" id="app_term" step="1" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Interest Rate (%) <span class="required-star">*</span></label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="interest_rate" id="app_rate" step="0.01" min="0" required>
                                <button type="button" class="btn btn-light border" title="Use product rate" onclick="document.getElementById('app_rate').value = document.getElementById('selectedRate').value">Use product</button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Loan Officer <span class="required-star">*</span></label>
                            <select class="form-select" name="loan_officer_id" required>
                                <option value="">— Select officer —</option>
                                <?php foreach ($officers as $o): ?>
                                    <option value="<?php echo (int)$o['user_id']; ?>" <?php echo (int)$o['user_id'] === currentUserId() ? 'selected' : ''; ?>>
                                        <?php echo Helpers::e($o['first_name'] . ' ' . $o['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Application Date</label>
                            <input type="date" class="form-control" name="application_date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Purpose of Loan</label>
                            <textarea class="form-control" name="purpose" rows="2" placeholder="e.g. Working capital restock for the shop"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-file-circle-plus me-1"></i>Create &amp; Start Analysis</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
/* Live loan application search (name / phone / NIDA / app code, honors status filter) */
(function () {
    var q = document.getElementById('searchQ');
    var clearBtn = document.getElementById('searchClear');
    var countEl = document.getElementById('searchCount');
    var tbody = document.getElementById('applicationsTbody');
    var form = document.getElementById('searchForm');
    var searchBtn = document.getElementById('searchBtn');
    var debounceTimer = null;
    var activeRequest = null;

    function liveSearch() {
        if (activeRequest) activeRequest.abort();
        var controller = new AbortController();
        activeRequest = controller;
        searchBtn.disabled = true;
        searchBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Searching';

        var status = document.querySelector('#searchForm input[name="status"]').value;
        var url = 'ajax/search-applications.php?q=' + encodeURIComponent(q.value.trim())
            + '&status=' + encodeURIComponent(status);

        fetch(url, {signal: controller.signal})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.ok) {
                    tbody.innerHTML = data.html;
                    countEl.textContent = data.count + ' result' + (data.count === 1 ? '' : 's');
                    clearBtn.hidden = data.count === 0 && q.value.trim() === '';
                }
            })
            .catch(function (e) {
                if (e.name !== 'AbortError') {
                    tbody.innerHTML = '<tr><td colspan="9" class="table-empty">Search failed. Please try again.</td></tr>';
                }
            })
            .finally(function () {
                if (activeRequest === controller) activeRequest = null;
                searchBtn.disabled = false;
                searchBtn.innerHTML = '<i class="fa-solid fa-magnifying-glass me-1"></i>Search';
            });
    }

    q.addEventListener('input', function () {
        clearBtn.hidden = q.value.trim() === '';
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(liveSearch, 250);
    });

    clearBtn.addEventListener('click', function () {
        q.value = '';
        clearBtn.hidden = true;
        clearTimeout(debounceTimer);
        liveSearch();
        q.focus();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(debounceTimer);
        liveSearch();
    });
})();

/* ── Customer AJAX picker ─────────────────────────────────────── */
(function () {
    var hiddenId = document.getElementById('app_customer');
    var input = document.getElementById('cp_input');
    var clearBtn = document.getElementById('cp_clear');
    var chip = document.getElementById('cp_chip');
    var chipText = document.getElementById('cp_chip_text');
    var chipX = document.getElementById('cp_chip_x');
    var warning = document.getElementById('cp_warning');
    var results = document.getElementById('cp_results');
    var debounceTimer = null;
    var activeRequest = null;
    var selected = null;

    var preselect = <?php echo $preselectCustomer ? json_encode([
        'customer_id' => (int)$preselectCustomer['customer_id'],
        'name' => trim($preselectCustomer['first_name'] . ' ' . ($preselectCustomer['middle_name'] ?? '') . ' ' . $preselectCustomer['last_name']),
        'customer_code' => $preselectCustomer['customer_code'],
        'phone_number' => $preselectCustomer['phone_number'],
    ], JSON_UNESCAPED_UNICODE) : 'null'; ?>;
    window.cpApplyPreselect = function () { if (preselect) selectCustomer(preselect); };
    window.cpApplyPreselect();

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function selectCustomer(c) {
        selected = c;
        hiddenId.value = c.customer_id;
        chipText.textContent = c.name + ' (' + c.customer_code + ') — ' + (c.phone_number || '—');
        chip.classList.remove('d-none');
        warning.innerHTML = '';
        warning.classList.add('d-none');
        if (parseInt(c.active_loans, 10) > 0) {
            warning.innerHTML = '<i class="fa-solid fa-circle-exclamation me-1"></i>Client has ' + c.active_loans +
                ' active loan' + (c.active_loans === 1 ? '' : 's') + ' — review before creating this application.';
            warning.classList.remove('d-none');
        }
        input.value = '';
        clearBtn.hidden = true;
        results.classList.add('d-none');
        results.innerHTML = '';
    }

    function clearSelection() {
        selected = null;
        hiddenId.value = '';
        chip.classList.add('d-none');
        chipText.textContent = '';
        warning.innerHTML = '';
        warning.classList.add('d-none');
        input.value = '';
    }

    function renderResults(items) {
        results.innerHTML = '';
        if (!items.length) {
            results.innerHTML = '<div class="cp-empty">No customers found</div>';
        } else {
            items.forEach(function (it) {
                var row = document.createElement('div');
                row.className = 'cp-item';
                var warn = parseInt(it.active_loans, 10) > 0
                    ? '<span class="cp-item-warn"><i class="fa-solid fa-circle-exclamation"></i> ' + it.active_loans + ' active</span>'
                    : '';
                row.innerHTML =
                    '<div><strong>' + esc(it.name) + '</strong>' +
                    '<small class="d-block">' + esc(it.customer_code) + ' &middot; ' + esc(it.phone_number || '—') + '</small></div>' +
                    warn;
                row.addEventListener('click', function () { selectCustomer(it); });
                results.appendChild(row);
            });
        }
        results.classList.remove('d-none');
    }

    function runSearch() {
        if (activeRequest) activeRequest.abort();
        var controller = new AbortController();
        activeRequest = controller;
        fetch('ajax/customer-picker.php?q=' + encodeURIComponent(input.value.trim()), {signal: controller.signal})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.ok) renderResults(data.results);
            })
            .catch(function (e) {
                if (e.name !== 'AbortError') {
                    results.innerHTML = '<div class="cp-empty">Search failed</div>';
                    results.classList.remove('d-none');
                }
            })
            .finally(function () { if (activeRequest === controller) activeRequest = null; });
    }

    input.addEventListener('input', function () {
        var v = input.value.trim();
        clearBtn.hidden = v === '';
        if (v === '') {
            results.classList.add('d-none');
            return;
        }
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(runSearch, 250);
    });

    input.addEventListener('focus', function () {
        if (input.value.trim() !== '' && results.innerHTML !== '') results.classList.remove('d-none');
    });

    clearBtn.addEventListener('click', function () {
        input.value = '';
        clearBtn.hidden = true;
        results.classList.add('d-none');
        input.focus();
    });

    chipX.addEventListener('click', clearSelection);

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.customer-picker')) results.classList.add('d-none');
    });

    window.clearCustomerPicker = clearSelection;
})();

function openCreate() {
    document.getElementById('applicationForm').reset();
    if (typeof clearCustomerPicker === 'function') clearCustomerPicker();
    if (typeof cpApplyPreselect === 'function') cpApplyPreselect();
}

function onProductChange() {
    var sel = document.getElementById('app_product');
    var opt = sel.options[sel.selectedIndex];
    var ranges = document.getElementById('productRanges');
    if (!opt || opt.value === '') {
        ranges.classList.add('d-none');
        ranges.innerHTML = '';
        return;
    }
    var d = opt.dataset;
    document.getElementById('selectedRate').value = d.rate;
    document.getElementById('app_rate').value = d.rate;

    var cur = '<?php echo Helpers::e(SettingsService::currency()); ?>';
    function money(v) {
        var n = parseFloat(v);
        return n.toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 0});
    }
    function termType(t) { return t === 'annually' ? 'year(s)' : 'month(s)'; }
    function titleCase(s) { return String(s || '').replace(/_/g, ' ').replace(/\b\w/g, function (m) { return m.toUpperCase(); }); }

    var ratePct = parseFloat(d.rate) > 0 ? parseFloat(d.rate).toLocaleString('en-US') + '%' : 'Product default';
    var term = parseFloat(d.minterm) === parseFloat(d.maxterm)
        ? d.minterm + ' ' + termType(d.termtype)
        : d.minterm + ' – ' + d.maxterm + ' ' + termType(d.termtype);

    ranges.innerHTML =
        '<div class="pr-row"><span>Amount</span><strong>' + cur + ' ' + money(d.min) + ' – ' + money(d.max) + '</strong></div>' +
        '<div class="pr-row"><span>Term</span><strong>' + term + '</strong></div>' +
        '<div class="pr-row"><span>Interest</span><strong>' + ratePct + ' (' + titleCase(d.method) + ')</strong></div>' +
        '<div class="pr-row"><span>Repayment</span><strong>' + titleCase(d.repay) + '</strong></div>';
    ranges.classList.remove('d-none');
}
</script>

<?php include 'includes/footer.php'; ?>