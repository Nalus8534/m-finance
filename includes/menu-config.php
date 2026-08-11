<?php
/**
 * MICROFINANCE SYSTEM — Navigation configuration with role access
 *
 * Sections render in order; each item has a roles whitelist.
 */

$NAV_SECTIONS = [
    'Overview' => [
        'dashboard'  => ['label' => 'Dashboard', 'url' => 'index.php', 'icon' => 'fa-solid fa-gauge-high', 'roles' => ['admin', 'loan_officer', 'cashier', 'manager', 'hr']],
    ],
    'Customers & Loans' => [
        'customers'          => ['label' => 'Customers', 'url' => 'customers.php', 'icon' => 'fa-solid fa-users', 'roles' => ['admin', 'loan_officer', 'manager']],
        'loan_applications'  => ['label' => 'Loan Applications', 'url' => 'loan-applications.php', 'icon' => 'fa-solid fa-file-signature', 'roles' => ['admin', 'loan_officer', 'manager', 'cashier']],
        'analytics'          => ['label' => 'Customer Analysis', 'url' => 'customer_analyses.php', 'icon' => 'fa-solid fa-magnifying-glass-chart', 'roles' => ['admin', 'loan_officer', 'manager']],
        'calculator'         => ['label' => 'Loan Calculator', 'url' => 'calculator.php', 'icon' => 'fa-solid fa-calculator', 'roles' => ['admin', 'loan_officer', 'manager', 'cashier']],
        'loans'              => ['label' => 'Loans', 'url' => 'loans.php', 'icon' => 'fa-solid fa-hand-holding-dollar', 'roles' => ['admin', 'cashier']],
        'loan_products'      => ['label' => 'Loan Products', 'url' => 'loan-products.php', 'icon' => 'fa-solid fa-boxes-stacked', 'roles' => ['admin', 'manager']],
    ],
    'Collections' => [
        'collections'         => ['label' => 'Record Collection', 'url' => 'collections.php', 'icon' => 'fa-solid fa-money-bill-transfer', 'roles' => ['admin', 'cashier', 'manager']],
        'due_payments'        => ['label' => 'Due Payments', 'url' => 'due-payments.php', 'icon' => 'fa-solid fa-calendar-check', 'roles' => ['admin', 'cashier', 'manager']],
        'overdue_loans'       => ['label' => 'Overdue Loans', 'url' => 'overdue-loans.php', 'icon' => 'fa-solid fa-triangle-exclamation', 'roles' => ['admin', 'manager', 'loan_officer']],
        'penalty_configuration' => ['label' => 'Penalty Configuration', 'url' => 'penalty-configuration.php', 'icon' => 'fa-solid fa-sliders', 'roles' => ['admin', 'manager']],
    ],
    'Finance' => [
        'income'             => ['label' => 'Income', 'url' => 'income.php', 'icon' => 'fa-solid fa-arrow-trend-up', 'roles' => ['admin', 'manager', 'cashier']],
        'income_categories'  => ['label' => 'Income Categories', 'url' => 'income-categories.php', 'icon' => 'fa-solid fa-tags', 'roles' => ['admin', 'manager']],
        'expenses'           => ['label' => 'Expenses', 'url' => 'expenses.php', 'icon' => 'fa-solid fa-arrow-trend-down', 'roles' => ['admin', 'manager', 'cashier']],
        'expense_categories' => ['label' => 'Expense Categories', 'url' => 'expense-categories.php', 'icon' => 'fa-solid fa-receipt', 'roles' => ['admin', 'manager']],
    ],
    'Human Resources' => [
        'staff_management'   => ['label' => 'Staff', 'url' => 'staff-management.php', 'icon' => 'fa-solid fa-id-badge', 'roles' => ['admin', 'hr']],
        'attendance'         => ['label' => 'Attendance', 'url' => 'attendance-management.php', 'icon' => 'fa-solid fa-clock', 'roles' => ['admin', 'hr']],
        'leave'              => ['label' => 'Leave Management', 'url' => 'leave-management.php', 'icon' => 'fa-solid fa-umbrella-beach', 'roles' => ['admin', 'hr']],
        'my_leaves'          => ['label' => 'My Leave Requests', 'url' => 'my-leaves.php', 'icon' => 'fa-solid fa-plane-departure', 'roles' => ['admin', 'loan_officer', 'cashier', 'manager', 'hr']],
        'payroll'            => ['label' => 'Payroll', 'url' => 'payroll-management.php', 'icon' => 'fa-solid fa-coins', 'roles' => ['admin', 'hr']],
    ],
    'Reports' => [
        'reports'            => ['label' => 'Report Center', 'url' => 'reports.php', 'icon' => 'fa-solid fa-chart-column', 'roles' => ['admin', 'loan_officer', 'cashier', 'manager', 'hr']],
        'financial_reports'  => ['label' => 'Financial Reports', 'url' => 'financial-reports.php', 'icon' => 'fa-solid fa-scale-balanced', 'roles' => ['admin', 'manager']],
        'portfolio_report'   => ['label' => 'Loan Portfolio', 'url' => 'portfolio-reports.php', 'icon' => 'fa-solid fa-folder-tree', 'roles' => ['admin', 'manager']],
        'par_report'         => ['label' => 'PAR Report', 'url' => 'par-report.php', 'icon' => 'fa-solid fa-percent', 'roles' => ['admin', 'manager', 'loan_officer']],
    ],
    'Administration' => [
        'users'              => ['label' => 'Users', 'url' => 'users.php', 'icon' => 'fa-solid fa-user-gear', 'roles' => ['admin']],
        'notifications'      => ['label' => 'Notifications', 'url' => 'notifications.php', 'icon' => 'fa-solid fa-bell', 'roles' => ['admin', 'loan_officer', 'cashier', 'manager', 'hr']],
    ],
];

function navForRole(string $role): array
{
    global $NAV_SECTIONS;
    $out = [];
    foreach ($NAV_SECTIONS as $section => $items) {
        $filtered = array_filter($items, function ($item) use ($role) {
            return in_array($role, $item['roles'], true);
        });
        if ($filtered) {
            $out[$section] = $filtered;
        }
    }
    return $out;
}