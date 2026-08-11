<?php
namespace App\Services;

/**
 * MICROFINANCE SYSTEM — Loan lifecycle operations
 */
class LoanService
{
    /**
     * Create a loan row + generate its repayment schedule.
     */
    public static function createLoan(array $data): int
    {
        global $conn;

        $loanCode       = $data['loan_code'];
        $applicationId  = (int)$data['application_id'];
        $customerId     = (int)$data['customer_id'];
        $productId      = (int)$data['product_id'];
        $principal      = (float)$data['principal_amount'];
        $rate           = (float)$data['interest_rate'];
        $method         = $data['interest_method'] ?? 'declining';
        $term           = (int)$data['term_months'];
        $startDate      = $data['start_date'] ?? date('Y-m-d');
        $createdBy      = (int)($data['created_by'] ?? 0);

        $schedule = LoanCalculator::schedule($principal, $rate, $term, $method, 'monthly', $startDate);
        $totalInterest = array_sum(array_column($schedule, 'interest_due'));
        $totalInterest = $method === 'discount' ? $principal * ($rate / 100) * ($term / 12) : $totalInterest;
        $totalPayable  = $method === 'discount' ? $principal : $principal + $totalInterest;
        $disbursed     = (float)($data['disbursed_amount'] ?? $principal);
        $endDate       = count($schedule) > 0 ? end($schedule)['due_date'] : null;

        $stmt = $conn->prepare(
            "INSERT INTO loans (loan_code, application_id, customer_id, product_id, principal_amount,
                interest_rate, interest_method, total_interest, total_amount_payable, disbursed_amount,
                term_months, start_date, end_date, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)"
        );
        if (!$stmt) return 0;
        $stmt->bind_param(
            'siiididdddisdi',
            $loanCode, $applicationId, $customerId, $productId, $principal,
            $rate, $method, $totalInterest, $totalPayable, $disbursed,
            $term, $startDate, $endDate, $createdBy
        );
        $stmt->execute();
        $loanId = $stmt->insert_id;

        if ($loanId > 0) {
            self::insertSchedule($loanId, $schedule);
        }
        return $loanId;
    }

    public static function getLoan(int $loanId): ?array
    {
        global $conn;
        $stmt = $conn->prepare("SELECT * FROM loans WHERE loan_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param('i', $loanId);
        $stmt->execute();
        $res = $stmt->get_result();
        return $res->fetch_assoc() ?: null;
    }

    public static function getSchedule(int $loanId): array
    {
        global $conn;
        $stmt = $conn->prepare(
            "SELECT * FROM repayment_schedule WHERE loan_id = ? ORDER BY installment_number ASC"
        );
        if (!$stmt) return [];
        $stmt->bind_param('i', $loanId);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Regenerate schedule from scracth (used when re-disbursing/editing terms).
     * Deletes existing rows and rebuilds via LoanCalculator.
     */
    public static function regenerateSchedule(int $loanId, float $principal, float $rate, string $method, int $term, string $startDate): bool
    {
        global $conn;
        $rows = LoanCalculator::schedule($principal, $rate, $term, $method, 'monthly', $startDate);
        $stmt = $conn->prepare("DELETE FROM repayment_schedule WHERE loan_id = ?");
        if (!$stmt) return false;
        $stmt->bind_param('i', $loanId);
        $stmt->execute();

        $totalInterest = array_sum(array_column($rows, 'interest_due'));
        $totalInterest = $method === 'discount' ? $principal * ($rate / 100) * ($term / 12) : $totalInterest;
        $endDate = count($rows) > 0 ? end($rows)['due_date'] : null;

        $upd = $conn->prepare(
            "UPDATE loans SET total_interest = ?, total_amount_payable = ?, end_date = ?
             WHERE loan_id = ?"
        );
        $totalPayable = $method === 'discount' ? $principal : $principal + $totalInterest;
        if ($upd) {
            $upd->bind_param('ddsi', $totalInterest, $totalPayable, $endDate, $loanId);
            $upd->execute();
        }

        return self::insertSchedule($loanId, $rows);
    }

    public static function insertSchedule(int $loanId, array $rows): bool
    {
        global $conn;
        if (empty($rows)) return false;
        $stmt = $conn->prepare(
            "INSERT INTO repayment_schedule (loan_id, installment_number, due_date, principal_due,
                interest_due, penalty_due, total_due, principal_paid, interest_paid, penalty_paid,
                total_paid, status, days_overdue)
             VALUES (?, ?, ?, ?, ?, 0, ?, 0, 0, 0, 0, 'pending', 0)"
        );
        if (!$stmt) return false;
        foreach ($rows as $r) {
            $stmt->bind_param('iisddd', $loanId, $r['installment_number'], $r['due_date'],
                $r['principal_due'], $r['interest_due'], $r['total_due']);
            $stmt->execute();
        }
        return true;
    }

    /**
     * Amount still owed (principal + interest + penalty) from schedule rows.
     */
    public static function outstanding(int $loanId): float
    {
        global $conn;
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(total_due - total_paid), 0) AS o FROM repayment_schedule WHERE loan_id = ?"
        );
        if (!$stmt) return 0.0;
        $stmt->bind_param('i', $loanId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (float)($row['o'] ?? 0);
    }

    /**
     * Principal still outstanding (uses schedule principal due minus paid).
     */
    public static function outstandingPrincipal(int $loanId): float
    {
        global $conn;
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(principal_due - principal_paid), 0) AS o FROM repayment_schedule WHERE loan_id = ?"
        );
        if (!$stmt) return 0.0;
        $stmt->bind_param('i', $loanId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (float)($row['o'] ?? 0);
    }

    /**
     * Total paid according to the uniform payments ledger.
     */
    public static function paidAmount(int $loanId): float
    {
        global $conn;
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(amount), 0) AS p FROM payments WHERE loan_id = ? AND status = 'completed'"
        );
        if (!$stmt) return 0.0;
        $stmt->bind_param('i', $loanId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (float)($row['p'] ?? 0);
    }

    public static function updateStatus(int $loanId, string $status): bool
    {
        global $conn;
        $stmt = $conn->prepare("UPDATE loans SET status = ? WHERE loan_id = ?");
        if (!$stmt) return false;
        $stmt->bind_param('si', $status, $loanId);
        return $stmt->execute();
    }

    /**
     * Business rule: if every schedule row is fully paid the loan is completed.
     */
    public static function refreshLoanStatus(int $loanId): string
    {
        global $conn;
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total, COUNT(CASE WHEN status = 'paid' THEN 1 END) AS paid
             FROM repayment_schedule WHERE loan_id = ?"
        );
        if (!$stmt) return 'active';
        $stmt->bind_param('i', $loanId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ((int)($row['total'] ?? 0) > 0 && (int)($row['total'] ?? 0) === (int)($row['paid'] ?? 0)) {
            self::updateStatus($loanId, 'completed');
            return 'completed';
        }
        return 'active';
    }
}