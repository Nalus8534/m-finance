<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'loan_officer', 'manager']);

$page_title = 'Customers';

/* —— actions ——————————————————————————————————————————————————— */
$actionMsg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $code = 'CUST' . date('YmdHis') . rand(10, 99);
        $stmt = $conn->prepare(
            "INSERT INTO customers (customer_code, first_name, middle_name, last_name, id_number, id_type,
                date_of_birth, gender, marital_status, phone_number, alt_phone_number, email, home_address,
                business_name, business_form, business_registration_number, business_commencement_date,
                business_activity, is_employed, employer_name, designation, business_type, business_location,
                business_address, family_members, monthly_income, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $cFirstName = $_POST['first_name'];
        $cMiddleName = $_POST['middle_name'] ?? '';
        $cLastName = $_POST['last_name'];
        $cIdNumber = $_POST['id_number'];
        $cIdType = $_POST['id_type'];
        $cDob = $_POST['date_of_birth'] ?: null;
        $cGender = $_POST['gender'] ?: null;
        $cMarital = $_POST['marital_status'] ?: null;
        $cPhone = $_POST['phone_number'];
        $cAltPhone = $_POST['alt_phone_number'] ?? '';
        $cEmail = $_POST['email'] ?? '';
        $cHome = $_POST['home_address'] ?? '';
        $cBizName = $_POST['business_name'] ?? '';
        $cBizForm = $_POST['business_form'] ?? '';
        $cBizReg = $_POST['business_registration_number'] ?? '';
        $cBizCommence = $_POST['business_commencement_date'] ?: null;
        $cBizActivity = $_POST['business_activity'] ?? '';
        $cEmployed = isset($_POST['is_employed']) ? 1 : 0;
        $cEmployer = $_POST['employer_name'] ?? '';
        $cDesignation = $_POST['designation'] ?? '';
        $cBizType = $_POST['business_type'] ?? '';
        $cBizLocation = $_POST['business_location'] ?? '';
        $cBizAddress = $_POST['business_address'] ?? '';
        $cFamily = (int)($_POST['family_members'] ?? 0);
        $cMonthlyIncome = (float)($_POST['monthly_income'] ?? 0);
        $cCreator = currentUserId();
        $stmt->bind_param(
            'sssssssssssssssssssssssssdi',
            $code,
            $cFirstName, $cMiddleName, $cLastName,
            $cIdNumber, $cIdType,
            $cDob,
            $cGender, $cMarital,
            $cPhone, $cAltPhone, $cEmail,
            $cHome,
            $cBizName, $cBizForm, $cBizReg,
            $cBizCommence, $cBizActivity,
            $cEmployed,
            $cEmployer, $cDesignation,
            $cBizType, $cBizLocation, $cBizAddress,
            $cFamily, $cMonthlyIncome,
            $cCreator
        );
        $stmt->execute();
        $id = $conn->insert_id;
        logAudit(currentUserId(), 'CREATE_CUSTOMER', 'customers', $id, null, ['code' => $code]);
        flash('success', 'Customer ' . $_POST['first_name'] . ' ' . $_POST['last_name'] . ' registered (CUST No: ' . $code . ').');
        redirect('customer-details.php?id=' . $id);
    }

    if ($action === 'update') {
        $stmt = $conn->prepare(
            "UPDATE customers SET first_name = ?, middle_name = ?, last_name = ?, id_number = ?, id_type = ?,
                date_of_birth = ?, gender = ?, marital_status = ?, phone_number = ?, alt_phone_number = ?,
                email = ?, home_address = ?, business_name = ?, business_form = ?,
                business_registration_number = ?, business_commencement_date = ?, business_activity = ?,
                is_employed = ?, employer_name = ?, designation = ?, business_type = ?,
                business_location = ?, business_address = ?, family_members = ?, monthly_income = ?
             WHERE customer_id = ?"
        );
        $cFirstName = $_POST['first_name'];
        $cMiddleName = $_POST['middle_name'] ?? '';
        $cLastName = $_POST['last_name'];
        $cIdNumber = $_POST['id_number'];
        $cIdType = $_POST['id_type'];
        $cDob = $_POST['date_of_birth'] ?: null;
        $cGender = $_POST['gender'] ?: null;
        $cMarital = $_POST['marital_status'] ?: null;
        $cPhone = $_POST['phone_number'];
        $cAltPhone = $_POST['alt_phone_number'] ?? '';
        $cEmail = $_POST['email'] ?? '';
        $cHome = $_POST['home_address'] ?? '';
        $cBizName = $_POST['business_name'] ?? '';
        $cBizForm = $_POST['business_form'] ?? '';
        $cBizReg = $_POST['business_registration_number'] ?? '';
        $cBizCommence = $_POST['business_commencement_date'] ?: null;
        $cBizActivity = $_POST['business_activity'] ?? '';
        $cEmployed = isset($_POST['is_employed']) ? 1 : 0;
        $cEmployer = $_POST['employer_name'] ?? '';
        $cDesignation = $_POST['designation'] ?? '';
        $cBizType = $_POST['business_type'] ?? '';
        $cBizLocation = $_POST['business_location'] ?? '';
        $cBizAddress = $_POST['business_address'] ?? '';
        $cFamily = (int)($_POST['family_members'] ?? 0);
        $cMonthlyIncome = (float)($_POST['monthly_income'] ?? 0);
        $cCustomerId = (int)$_POST['customer_id'];
        $stmt->bind_param(
            'ssssssssssssssssssssssssdi',
            $cFirstName, $cMiddleName, $cLastName,
            $cIdNumber, $cIdType,
            $cDob, $cGender, $cMarital,
            $cPhone, $cAltPhone, $cEmail,
            $cHome,
            $cBizName, $cBizForm,
            $cBizReg, $cBizCommence,
            $cBizActivity,
            $cEmployed,
            $cEmployer, $cDesignation,
            $cBizType, $cBizLocation, $cBizAddress,
            $cFamily, $cMonthlyIncome,
            $cCustomerId
        );
        $stmt->execute();
        logAudit(currentUserId(), 'UPDATE_CUSTOMER', 'customers', $cCustomerId);
        flash('success', 'Customer details updated.');
        redirect('customer-details.php?id=' . $cCustomerId);
    }

    if ($action === 'delete') {
        $id = (int)$_POST['customer_id'];
        $loanCheck = $conn->query("SELECT COUNT(*) AS c FROM loans WHERE customer_id = $id")->fetch_assoc();
        $appCheck = $conn->query("SELECT COUNT(*) AS c FROM loan_applications WHERE customer_id = $id")->fetch_assoc();
        if ($loanCheck['c'] > 0 || $appCheck['c'] > 0) {
            flash('error', 'Customer has loan records and cannot be deleted.');
        } else {
            $stmt = $conn->prepare("DELETE FROM customers WHERE customer_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            logAudit(currentUserId(), 'DELETE_CUSTOMER', 'customers', $id);
            flash('success', 'Customer deleted.');
        }
        redirect('customers.php');
    }
}

/* —— data —————————————————————————————————————————————————————— */
$searchQ = trim($_GET['q'] ?? '');
$searchWhere = '';
if ($searchQ !== '') {
    $qName = $conn->real_escape_string($searchQ);
    $qDigits = $conn->real_escape_string(preg_replace('/\D/', '', $searchQ));
    $searchWhere = "WHERE c.first_name LIKE '%$qName%'
        OR c.middle_name LIKE '%$qName%'
        OR c.last_name LIKE '%$qName%'";
    if ($qDigits !== '') {
        $searchWhere .= " OR REPLACE(c.id_number, '-', '') LIKE '%$qDigits%'
            OR REPLACE(c.phone_number, ' ', '') LIKE '%$qDigits%'
            OR REPLACE(c.alt_phone_number, ' ', '') LIKE '%$qDigits%'";
    }
}
$customers = $conn->query(
    "SELECT c.*,
        (SELECT COUNT(*) FROM loans l WHERE l.customer_id = c.customer_id) AS loan_count,
        (SELECT COUNT(*) FROM loan_applications a WHERE a.customer_id = c.customer_id) AS app_count
     FROM customers c $searchWhere ORDER BY c.customer_id DESC"
)->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Customers</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Customers</li>
            </ol>
        </nav>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#customerModal" onclick="openCreate()">
        <i class="fa-solid fa-user-plus me-1"></i>New Customer
    </button>
</div>

<div class="card table-card">
    <div class="card-body">
        <div class="search-bar mb-3">
    <form method="get" action="customers.php" id="searchForm" autocomplete="off">
        <div class="search-input-wrap">
            <i class="fa-solid fa-magnifying-glass search-input-icon"></i>
            <input type="text" id="searchQ" name="q"
                   value="<?php echo Helpers::e($searchQ); ?>"
                   placeholder="Search by name, middle name or NIDA…"
                   maxlength="23">
            <button type="button" class="search-clear" id="searchClear" <?php echo $searchQ === '' ? 'hidden' : ''; ?> title="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <button class="btn btn-primary" type="submit" id="searchBtn">
            <i class="fa-solid fa-magnifying-glass me-1"></i>Search
        </button>
        <span class="search-count" id="searchCount"><?php echo count($customers); ?> result<?php echo count($customers) === 1 ? '' : 's'; ?></span>
    </form>
</div>

<table class="table table-hover" id="customersTable">
    <thead>
    <tr>
        <th>Customer</th>
        <th>Contact</th>
        <th>Business</th>
        <th>ID Number</th>
        <th>Loans</th>
        <th>Registered</th>
        <th class="text-end">Actions</th>
    </tr>
    </thead>
    <tbody id="customersTbody">
    <?php include 'includes/customer-rows.php'; ?>
    </tbody>
</table>
    </div>
</div>

<!-- Create / Edit modal -->
<div class="modal fade" id="customerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="post" id="customerForm">
                <input type="hidden" name="action" id="customerAction" value="create">
                <input type="hidden" name="customer_id" id="customerId">
                <div class="modal-header">
                    <h5 class="modal-title" id="customerModalTitle">New Customer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="form-section-title">Personal Details</div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">First Name <span class="required-star">*</span></label>
                            <input type="text" class="form-control" name="first_name" id="f_first_name" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Middle Name</label>
                            <input type="text" class="form-control" name="middle_name" id="f_middle_name">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Last Name <span class="required-star">*</span></label>
                            <input type="text" class="form-control" name="last_name" id="f_last_name" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">ID Type</label>
                            <select class="form-select" name="id_type" id="f_id_type">
                                <option value="national_id">National ID</option>
                                <option value="passport">Passport</option>
                                <option value="driving_license">Driving License</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">ID Number <span class="required-star">*</span></label>
                            <input type="text" class="form-control" name="id_number" id="f_id_number" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Date of Birth</label>
                            <input type="date" class="form-control" name="date_of_birth" id="f_dob">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Gender</label>
                            <select class="form-select" name="gender" id="f_gender">
                                <option value="">—</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Marital Status</label>
                            <select class="form-select" name="marital_status" id="f_marital">
                                <option value="">—</option>
                                <option value="single">Single</option>
                                <option value="married">Married</option>
                                <option value="divorced">Divorced</option>
                                <option value="widowed">Widowed</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-section-title">Contact</div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Phone <span class="required-star">*</span></label>
                            <input type="text" class="form-control" name="phone_number" id="f_phone" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Alternative Phone</label>
                            <input type="text" class="form-control" name="alt_phone_number" id="f_alt_phone">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" id="f_email">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Home Address</label>
                            <input type="text" class="form-control" name="home_address" id="f_home_address">
                        </div>
                    </div>

                    <div class="form-section-title">Business Information</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Business Name</label>
                            <input type="text" class="form-control" name="business_name" id="f_business_name">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Business Form</label>
                            <input type="text" class="form-control" name="business_form" id="f_business_form" placeholder="e.g. Sole proprietorship">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Registration No.</label>
                            <input type="text" class="form-control" name="business_registration_number" id="f_business_reg">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Commencement Date</label>
                            <input type="date" class="form-control" name="business_commencement_date" id="f_business_start">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Business Activity</label>
                            <input type="text" class="form-control" name="business_activity" id="f_business_activity" placeholder="e.g. Retail trade">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Business Type</label>
                            <input type="text" class="form-control" name="business_type" id="f_business_type" placeholder="e.g. Retail">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Business Location</label>
                            <input type="text" class="form-control" name="business_location" id="f_business_location">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Business Address</label>
                            <input type="text" class="form-control" name="business_address" id="f_business_address">
                        </div>
                    </div>

                    <div class="form-section-title">Employment &amp; Household</div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="form-check form-switch mt-4">
                                <input class="form-check-input" type="checkbox" id="f_is_employed" name="is_employed" value="1">
                                <label class="form-check-label" for="f_is_employed">Is Employed</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Employer</label>
                            <input type="text" class="form-control" name="employer_name" id="f_employer_name">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Designation</label>
                            <input type="text" class="form-control" name="designation" id="f_designation">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Family Members</label>
                            <input type="number" class="form-control" name="family_members" id="f_family" min="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Monthly Income (<?php echo Helpers::e(SettingsService::currency()); ?>)</label>
                            <input type="number" class="form-control" name="monthly_income" id="f_income" min="0" step="0.01">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>Save Customer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete confirm -->
<form method="post" id="deleteForm" class="d-none">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="customer_id" id="deleteId">
</form>

<script>
/* NIDA auto-format: YYYYMMDD-XXXXX-XXXXX-XX (20 digits, Tanzania) */
(function () {
    var q = document.getElementById('searchQ');
    var clearBtn = document.getElementById('searchClear');
    var countEl = document.getElementById('searchCount');
    var tbody = document.getElementById('customersTbody');
    var form = document.getElementById('searchForm');
    var searchBtn = document.getElementById('searchBtn');
    var debounceTimer = null;
    var activeRequest = null;

    function digitsOnly(v) {
        return v.replace(/\D/g, '').slice(0, 20);
    }

    function formatNida(d) {
        var out = d.slice(0, 8);
        if (d.length > 8) out += '-' + d.slice(8, 13);
        if (d.length > 13) out += '-' + d.slice(13, 18);
        if (d.length > 18) out += '-' + d.slice(18, 20);
        return out;
    }

    function liveSearch() {
        if (activeRequest) activeRequest.abort();
        var controller = new AbortController();
        activeRequest = controller;
        searchBtn.disabled = true;
        searchBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Searching';

        fetch('ajax/search-customers.php?q=' + encodeURIComponent(q.value.trim()), {signal: controller.signal})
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
                    tbody.innerHTML = '<tr><td colspan="7" class="table-empty">Search failed. Please try again.</td></tr>';
                }
            })
            .finally(function () {
                if (activeRequest === controller) activeRequest = null;
                searchBtn.disabled = false;
                searchBtn.innerHTML = '<i class="fa-solid fa-magnifying-glass me-1"></i>Search';
            });
    }

    q.addEventListener('input', function () {
        var raw = q.value;
        if (/^[\d-]*$/.test(raw)) {
            var d = digitsOnly(raw);
            /* NIDA is 20 digits; phones are <=12. Only NIDA-format when clearly past phone length. */
            if (d.length >= 13) {
                var formatted = formatNida(d);
                if (formatted !== raw) q.value = formatted;
            }
        }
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

function openCreate() {
    document.getElementById('customerForm').reset();
    document.getElementById('customerAction').value = 'create';
    document.getElementById('customerId').value = '';
    document.getElementById('customerModalTitle').textContent = 'New Customer';
}

function openEdit(c) {
    document.getElementById('customerForm').reset();
    document.getElementById('customerAction').value = 'update';
    document.getElementById('customerId').value = c.customer_id;
    document.getElementById('customerModalTitle').textContent = 'Edit Customer — ' + c.first_name + ' ' + c.last_name;
    document.getElementById('f_first_name').value = c.first_name || '';
    document.getElementById('f_middle_name').value = c.middle_name || '';
    document.getElementById('f_last_name').value = c.last_name || '';
    document.getElementById('f_id_type').value = c.id_type || 'national_id';
    document.getElementById('f_id_number').value = c.id_number || '';
    document.getElementById('f_dob').value = c.date_of_birth || '';
    document.getElementById('f_gender').value = c.gender || '';
    document.getElementById('f_marital').value = c.marital_status || '';
    document.getElementById('f_phone').value = c.phone_number || '';
    document.getElementById('f_alt_phone').value = c.alt_phone_number || '';
    document.getElementById('f_email').value = c.email || '';
    document.getElementById('f_home_address').value = c.home_address || '';
    document.getElementById('f_business_name').value = c.business_name || '';
    document.getElementById('f_business_form').value = c.business_form || '';
    document.getElementById('f_business_reg').value = c.business_registration_number || '';
    document.getElementById('f_business_start').value = c.business_commencement_date || '';
    document.getElementById('f_business_activity').value = c.business_activity || '';
    document.getElementById('f_business_type').value = c.business_type || '';
    document.getElementById('f_business_location').value = c.business_location || '';
    document.getElementById('f_business_address').value = c.business_address || '';
    document.getElementById('f_is_employed').checked = c.is_employed == 1;
    document.getElementById('f_employer_name').value = c.employer_name || '';
    document.getElementById('f_designation').value = c.designation || '';
    document.getElementById('f_family').value = c.family_members || 0;
    document.getElementById('f_income').value = c.monthly_income || '';
    new bootstrap.Modal(document.getElementById('customerModal')).show();
}

function confirmDelete(id, name) {
    if (confirm('Delete customer "' + name + '"? This cannot be undone.')) {
        document.getElementById('deleteId').value = id;
        document.getElementById('deleteForm').submit();
    }
}
</script>

<?php include 'includes/footer.php'; ?>