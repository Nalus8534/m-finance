<?php
/**
 * MICROFINANCE SYSTEM — Seed Script
 * Run: php database/seed.php
 * Creates: admin user, default settings, 2 loan products, 1 demo customer.
 * Idempotent: safe to run multiple times.
 */

$conn = new mysqli('localhost', 'root', '', 'u839560293_involve');
if ($conn->connect_error) {
    fwrite(STDERR, "Connection failed: " . $conn->connect_error . PHP_EOL);
    exit(1);
}
$conn->set_charset('utf8mb4');

$seeded = [];

// ─── ADMIN USER ───────────────────────────────────────────────
$sql = "SELECT user_id FROM users WHERE username = 'admin'";
$res = $conn->query($sql);
if ($res && $res->num_rows > 0) {
    $seeded[] = "admin user (exists)";
} else {
    $hash = password_hash('Admin@123', PASSWORD_DEFAULT);
    $stmt = $conn->prepare(
        "INSERT INTO users (username, password_hash, email, first_name, last_name, role, phone_number, is_active)
         VALUES ('admin', ?, 'admin@involve.local', 'System', 'Administrator', 'admin', '0712000000', 1)"
    );
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    $seeded[] = "admin user (username: admin / password: Admin@123)";
}

// ─── SYSTEM SETTINGS ──────────────────────────────────────────
$settings = [
    'org_name'                => ['Microfinance System', 'Organization display name'],
    'org_phone'               => ['+255 712 000 000', 'Organization phone'],
    'org_email'               => ['info@involve.local', 'Organization email'],
    'org_address'             => ['Dar es Salaam, Tanzania', 'Organization address'],
    'currency'                => ['TZS', 'Display currency'],
    'penalty_enabled'         => ['1', 'Master switch for penalty calculation'],
    'default_penalty_rate'    => ['5', 'Default annual penalty rate (%)'],
    'penalty_grace_period'    => ['7', 'Days of grace before penalty accrues'],
    'auto_calculate_penalty'  => ['1', 'Auto-calculate penalty at payment time'],
    'penalty_calculation_method' => ['daily', 'daily|flat|percentage'],
    'minimum_penalty_amount'  => ['1000', 'Minimum penalty per installment'],
    'maximum_penalty_amount'  => ['0', 'Maximum penalty (0 = unlimited)'],
    'penalty_cap_percentage'  => ['0', 'Cap penalty as % of principal (0 = unlimited)'],
];
$stmt = $conn->prepare(
    "INSERT INTO system_settings (setting_key, setting_value, description)
     VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
);
foreach ($settings as $key => [$value, $desc]) {
    $stmt->bind_param('sss', $key, $value, $desc);
    $stmt->execute();
}
$seeded[] = count($settings) . " system settings";

// ─── LOAN PRODUCTS ────────────────────────────────────────────
$products = [
    ['PROD-GROUP', 'Group Lending', 'Group lending product for small business groups', 'declining', 5, 5.0, 24.0],
    ['PROD-SME',   'SME Growth Loan',  'Business growth loan for SMEs',                'flat',     3, 3.0, 36.0],
];
$stmt = $conn->prepare(
    "INSERT INTO loan_products (product_code, product_name, description, min_amount, max_amount,
        interest_rate, interest_method, min_term, max_term, term_type, repayment_frequency,
        penalty_rate, processing_fee_type, processing_fee_value, insurance_fee_type, insurance_fee_value, is_active)
     VALUES (?, ?, ?, 100000.00, 5000000.00, ?, ?, 1.0, ?, 'monthly', 'monthly',
        ?, 'percentage', 1.00, 'percentage', 0.50, 1)
     ON DUPLICATE KEY UPDATE product_name = VALUES(product_name)"
);
foreach ($products as [$code, $name, $desc, $method, $rate, $minTerm, $maxTerm]) {
    $stmt->bind_param('sssssdd', $code, $name, $desc, $method, $rate, $minTerm, $maxTerm);
    $stmt->execute();
}
$seeded[] = count($products) . ' loan products';

// ─── DEFAULT INCOME CATEGORIES ────────────────────────────────
$cats = [
    ['INC-INTEREST', 'Interest Income', 'Interest earned from loans'],
    ['INC-PENALTY',  'Penalty Income',  'Penalties collected on overdue loans'],
    ['INC-FEES',     'Processing Fees', 'Loan processing fees'],
    ['INC-INSURANCE','Insurance Fees',  'Loan insurance fees'],
];
$stmt = $conn->prepare(
    "INSERT INTO income_categories (category_code, category_name, description, is_active)
     VALUES (?, ?, ?, 1)
     ON DUPLICATE KEY UPDATE category_name = VALUES(category_name)"
);
foreach ($cats as [$code, $name, $desc]) {
    $stmt->bind_param('sss', $code, $name, $desc);
    $stmt->execute();
}
$seeded[] = count($cats) . ' income categories';

// ─── DEMO CUSTOMER ────────────────────────────────────────────
$sql = "SELECT customer_id FROM customers WHERE customer_code = 'CUST-DEMO-0001'";
$res = $conn->query($sql);
if ($res && $res->num_rows > 0) {
    $seeded[] = "demo customer (exists)";
} else {
    $stmt = $conn->prepare(
        "INSERT INTO customers (customer_code, first_name, middle_name, last_name, id_number, id_type,
            date_of_birth, gender, marital_status, phone_number, alt_phone_number, email, home_address,
            business_name, business_form, business_registration_number, business_commencement_date,
            business_activity, business_type, business_location, business_address, family_members, monthly_income, created_by)
         VALUES ('CUST-DEMO-0001', 'Asha', 'Salim', 'Mushi', '19820815001', 'national_id',
            '1982-08-15', 'female', 'married', '0712345678', '0755123456', 'asha.mushi@example.com', 'Kinondoni, Dar es Salaam',
            'Asha Fashion Boutique', 'sole_proprietor', 'REG-2019-0045', '2019-03-01',
            'Clothing retail', 'Retail', 'Mwenge Market, Kinondoni', 'Mwenge, Dar es Salaam', 4, 1200000.00, 1)"
    );
    $stmt->execute();
    $customerId = $conn->insert_id;

    $stmt = $conn->prepare(
        "INSERT INTO guarantors (customer_id, guarantor_name, relationship, phone_number, id_number, residence_address)
         VALUES (?, 'Juma Hassan', 'Brother', '0766112233', '19801111-00444', 'Mbezi Beach, Dar es Salaam')"
    );
    $stmt->bind_param('i', $customerId);
    $stmt->execute();

    $stmt = $conn->prepare(
        "INSERT INTO customer_references (customer_id, reference_name, relationship, phone_number, occupation, residence_address)
         VALUES (?, 'Neema Rajabu', 'Friend', '0777223344', 'Shopkeeper', 'Tandale, Dar es Salaam')"
    );
    $stmt->bind_param('i', $customerId);
    $stmt->execute();

    $seeded[] = "demo customer CUST-DEMO-0001 + guarantor + reference";
}

echo "Seed complete:" . PHP_EOL;
foreach ($seeded as $line) {
    echo "  - " . $line . PHP_EOL;
}
echo PHP_EOL . "Login: admin / Admin@123" . PHP_EOL;

$conn->close();