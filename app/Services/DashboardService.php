<?php
namespace App\Services;

/**
 * MICROFINANCE SYSTEM — Dashboard aggregates
 */
class DashboardService
{
    public static function stats(): array
    {
        global $conn;

        $get = function (string $sql, string $col) use ($conn) {
            $res = $conn->query($sql);
            return $res && ($row = $res->fetch_assoc()) ? (float)($row[$col] ?? 0) : 0.0;
        };

        $stats = [
            'total_customers'   => $get("SELECT COUNT(*) AS c FROM customers", 'c'),
            'active_loans'      => $get("SELECT COUNT(*) AS c FROM loans WHERE status = 'active'", 'c'),
            'total_disbursed'   => $get("SELECT COALESCE(SUM(disbursed_amount), 0) AS s FROM loans", 's'),
            'total_income'      => $get("SELECT COALESCE(SUM(amount), 0) AS s FROM income WHERE status IN ('verified','reconciled')", 's'),
            'total_interest'    => $get("SELECT COALESCE(SUM(amount), 0) AS s FROM income WHERE status IN ('verified','reconciled') AND category_id IN (SELECT category_id FROM income_categories WHERE category_code = 'INC-INTEREST')", 's'),
            'total_penalty'     => $get("SELECT COALESCE(SUM(amount), 0) AS s FROM income WHERE status IN ('verified','reconciled') AND category_id IN (SELECT category_id FROM income_categories WHERE category_code = 'INC-PENALTY')", 's'),
            'active_products'   => $get("SELECT COUNT(*) AS c FROM loan_products WHERE is_active = 1", 'c'),
            'avg_loan_size'     => $get("SELECT COALESCE(AVG(disbursed_amount), 0) AS s FROM loans WHERE status = 'active'", 's'),
            'overdue_loans'     => $get(
                "SELECT COUNT(DISTINCT loan_id) AS c FROM repayment_schedule WHERE status = 'overdue'",
                'c'
            ),
            'today_collections' => CollectionService::todayTotal(),
            'month_collections' => CollectionService::monthTotal(),
        ];

        $stats['overdue_amount'] = $get(
            "SELECT COALESCE(SUM(total_due - total_paid), 0) AS s FROM repayment_schedule WHERE status = 'overdue'",
            's'
        );

        $stats['outstanding'] = $get(
            "SELECT COALESCE(SUM(principal_due - principal_paid), 0) AS s FROM repayment_schedule",
            's'
        );

        // Applications by status
        $apps = ['total' => 0, 'pending' => 0, 'analyzed' => 0, 'approved' => 0, 'rejected' => 0, 'disbursed' => 0];
        $res = $conn->query("SELECT status, COUNT(*) AS c FROM loan_applications GROUP BY status");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $apps['total'] += (int)$row['c'];
                $apps[$row['status']] = (int)$row['c'];
            }
        }
        $stats['applications'] = $apps;

        // PAR 30: principal outstanding on loans with rows overdue 30+ days / total principal outstanding
        $parTotal = $get(
            "SELECT COALESCE(SUM(rs.principal_due - rs.principal_paid), 0) AS s
             FROM (SELECT loan_id, MAX(days_overdue) AS d FROM repayment_schedule WHERE status = 'overdue' GROUP BY loan_id) t
             JOIN repayment_schedule rs ON rs.loan_id = t.loan_id
             WHERE t.d >= 30 AND rs.status != 'paid'",
            's'
        );
        $loanPrincipalOut = $get(
            "SELECT COALESCE(SUM(principal_due - principal_paid), 0) AS s FROM repayment_schedule",
            's'
        );
        $stats['par_ratio'] = $loanPrincipalOut > 0 ? $parTotal / $loanPrincipalOut : 0.0;
        $stats['par_amount'] = $parTotal;

        // Collection rate: collected this month / due this month (incl. carried overdue)
        $dueThisMonth = $get(
            "SELECT COALESCE(SUM(total_due), 0) AS s FROM repayment_schedule
             WHERE YEAR(due_date) = YEAR(CURDATE()) AND MONTH(due_date) = MONTH(CURDATE())",
            's'
        );
        $collectedThisMonth = $get(
            "SELECT COALESCE(SUM(amount), 0) AS s FROM collection_transactions
             WHERE YEAR(payment_date) = YEAR(CURDATE()) AND MONTH(payment_date) = MONTH(CURDATE())",
            's'
        );
        $stats['collection_rate'] = $dueThisMonth > 0 ? $collectedThisMonth / $dueThisMonth : 0.0;

        // Due today
        $stats['today_due_count'] = $get(
            "SELECT COUNT(*) AS c FROM repayment_schedule WHERE due_date = CURDATE() AND status != 'paid'",
            'c'
        );
        $stats['today_due_amount'] = $get(
            "SELECT COALESCE(SUM(total_due - total_paid), 0) AS s FROM repayment_schedule WHERE due_date = CURDATE() AND status != 'paid'",
            's'
        );

        return $stats;
    }
}