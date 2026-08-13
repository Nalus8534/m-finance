<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier']);

$page_title = 'Loans';

$statusFilter = $_GET['status'] ?? '';
$productFilter = (int)($_GET['product_id'] ?? 0);
$searchQ = trim($_GET['q'] ?? '');

$where = "WHERE 1";
$params = [];
$types = '';
if (in_array($statusFilter, ['active', 'completed', 'defaulted', 'written_off', 'pending', 'approved', 'disbursed'], true)) {
    $where .= " AND l.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}
if ($productFilter > 0) {
    $where .= " AND l.product_id = ?";
    $params[] = $productFilter;
    $types .= 'i';
}
if ($searchQ !== '') {
    $qName = $conn->real_escape_string($searchQ);
    $qDigits = $conn->real_escape_string(preg_replace('/\D/', '', $searchQ));
    $where .= " AND (l.loan_code LIKE ? OR c.first_name LIKE ? OR c.middle_name LIKE ? OR c.last_name LIKE ? OR p.product_name LIKE ?";
    $params[] = "%$searchQ%";
    $params[] = "%$searchQ%";
    $params[] = "%$searchQ%";
    $params[] = "%$searchQ%";
    $params[] = "%$searchQ%";
    $types .= 'sssss';
    if ($qDigits !== '') {
        $where .= " OR REPLACE(c.id_number, '-', '') LIKE ? OR REPLACE(c.phone_number, ' ', '') LIKE ?";
        $params[] = "%$qDigits%";
        $params[] = "%$qDigits%";
        $types .= 'ss';
    }
    $where .= ')';
}

$sql = "SELECT l.*, c.first_name AS c_first, c.middle_name AS c_middle, c.last_name AS c_last, c.phone_number, p.product_name
        FROM loans l
        JOIN customers c ON c.customer_id = l.customer_id
        LEFT JOIN loan_products p ON p.product_id = l.product_id
        $where
        ORDER BY l.loan_id DESC";

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$loans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$products = $conn->query("SELECT product_id, product_name FROM loan_products WHERE is_active = 1 ORDER BY product_name")->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Loans</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Loans</li>
            </ol>
        </nav>
    </div>
</div>

<div class="card table-card">
    <div class="card-body">
        <div class="search-bar mb-3">
            <form method="get" action="loans.php" id="searchForm" autocomplete="off">
                <div class="search-input-wrap">
                    <i class="fa-solid fa-magnifying-glass search-input-icon"></i>
                    <input type="text" id="searchQ" name="q"
                           value="<?php echo Helpers::e($searchQ); ?>"
                           placeholder="Search by loan code, customer name, phone or NIDA…"
                           maxlength="50">
                    <button type="button" class="search-clear" id="searchClear" <?php echo $searchQ === '' ? 'hidden' : ''; ?> title="Clear search">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <select class="form-select" id="statusFilter" name="status" style="max-width:170px;">
                    <option value="">All statuses</option>
                    <?php foreach (['active' => 'Active', 'disbursed' => 'Disbursed', 'approved' => 'Approved', 'pending' => 'Pending', 'completed' => 'Completed', 'defaulted' => 'Defaulted', 'written_off' => 'Written Off'] as $k => $v): ?>
                        <option value="<?php echo $k; ?>" <?php echo $statusFilter === $k ? 'selected' : ''; ?>><?php echo $v; ?></option>
                    <?php endforeach; ?>
                </select>
                <select class="form-select" id="productFilter" name="product_id" style="max-width:200px;">
                    <option value="0">All products</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?php echo (int)$p['product_id']; ?>" <?php echo $productFilter === (int)$p['product_id'] ? 'selected' : ''; ?>><?php echo Helpers::e($p['product_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary" type="submit" id="searchBtn">
                    <i class="fa-solid fa-filter me-1"></i>Filter
                </button>
                <span class="search-count" id="searchCount"><?php echo count($loans); ?> loan<?php echo count($loans) === 1 ? '' : 's'; ?></span>
            </form>
        </div>

        <table class="table table-hover" id="loansTable">
            <thead>
            <tr>
                <th>Loan</th>
                <th>Customer</th>
                <th>Product</th>
                <th class="text-end">Principal</th>
                <th class="text-end">Interest</th>
                <th class="text-end">Payable</th>
                <th class="text-end">Outstanding</th>
                <th>Term</th>
                <th>End Date</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody id="loansTbody">
            <?php include 'includes/loan-rows.php'; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    var q = document.getElementById('searchQ');
    var clearBtn = document.getElementById('searchClear');
    var statusFilter = document.getElementById('statusFilter');
    var productFilter = document.getElementById('productFilter');
    var countEl = document.getElementById('searchCount');
    var tbody = document.getElementById('loansTbody');
    var form = document.getElementById('searchForm');
    var searchBtn = document.getElementById('searchBtn');
    var debounceTimer = null;
    var activeRequest = null;

    function liveSearch() {
        if (activeRequest) activeRequest.abort();
        var controller = new AbortController();
        activeRequest = controller;
        searchBtn.disabled = true;
        searchBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>';

        var url = 'ajax/search-loans.php?q=' + encodeURIComponent(q.value.trim())
            + '&status=' + encodeURIComponent(statusFilter.value)
            + '&product_id=' + encodeURIComponent(productFilter.value);

        fetch(url, {signal: controller.signal})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.ok) {
                    tbody.innerHTML = data.html;
                    countEl.textContent = data.count + ' loan' + (data.count === 1 ? '' : 's');
                }
            })
            .catch(function (e) {
                if (e.name !== 'AbortError') {
                    tbody.innerHTML = '<tr><td colspan="11" class="table-empty">Search failed. Please try again.</td></tr>';
                }
            })
            .finally(function () {
                if (activeRequest === controller) activeRequest = null;
                searchBtn.disabled = false;
                searchBtn.innerHTML = '<i class="fa-solid fa-filter me-1"></i>Filter';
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
    [statusFilter, productFilter].forEach(function (el) {
        el.addEventListener('change', function () {
            clearTimeout(debounceTimer);
            liveSearch();
        });
    });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(debounceTimer);
        liveSearch();
    });
})();
</script>

<?php include 'includes/footer.php'; ?>