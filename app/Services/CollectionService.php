<?php
namespace App\Services;

/**
 * MICROFINANCE SYSTEM — Collections: recording, allocation, income booking.
 *
 * Allocation order: penalty (auto or manual) -> interest -> principal.
 * On success the uniform `payments` ledger row is written and income rows
 * for interest + penalty are booked in the same transaction.
 */
class CollectionService
{
    /**
     * Record a collection against a loan.
     *
     * @return array{ok:bool,error?:string,collection_id?:int,penalty?:float,interest?:float,principal?:float,balance_after?:float}
     */
    public static function record(array $d): array
    {
        global $conn;
        $loanId     = (int)($d['loan_id'] ?? 0);
        $amount     = (float)($d['amount'] ?? 0);
        $payDate    = $d['payment_date'] ?? date('Y-m-d');
        $method     = $d['payment_method'] ?? 'cash';
        $reference  = trim((string)($d['reference_number'] ?? ''));
        $receivedBy = (int)($d['received_by'] ?? currentUserId());
        $manualPenalty = isset($d['manual_penalty']) && $d['manual_penalty'] !== '' ? (float)$d['manual_penalty'] : null;

        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'Amount must be greater than zero.'];
        }

        $loan = LoanService::getLoan($loanId);
        if (!$loan) {
            return ['ok' => false, 'error' => 'Loan not found.'];
        }

        $product = null;
        if ($loan['product_id']) {
            global $conn;
            $stmt = $conn->prepare("SELECT * FROM loan_products WHERE product_id = ?");
            $stmt->bind_param('i', $loan['product_id']);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) $product = $row;
        }

        $settings = SettingsService::penalty();
        $penaltyRate = $product ? ((float)($product['penalty_rate'] ?? 0)) : $settings['rate'];
        if ($penaltyRate <= 0) $penaltyRate = $settings['rate'];
        $method = in_array($method, ['cash', 'bank_transfer', 'mobile_money', 'cheque']) ? $method : 'cash';

        $conn->begin_transaction();

        try {
            /* 1 ── penalty ─────────────────────────────────────────── */
            $rows = LoanService::getSchedule($loanId);
            $unpaid = array_values(array_filter($rows, fn($r) => $r['status'] !== 'paid'));
            $oldestDue = !empty($unpaid)
                ? strtotime(min(array_column($unpaid, 'due_date')))
                : null;

            $penalty = $manualPenalty !== null ? $manualPenalty : 0.0;
            if ($manualPenalty === null && $settings['auto'] && $settings['enabled'] && $oldestDue !== null) {
                $daysOverdue = (int)floor(($payDate === date('Y-m-d')
                    ? (time() - $oldestDue) / 86400
                    : (strtotime($payDate) - $oldestDue) / 86400) - $settings['grace']);
                if ($daysOverdue > 0) {
                    $overduePrincipal = array_sum(array_map(
                        fn($r) => (float)$r['principal_due'] - (float)$r['principal_paid'],
                        $unpaid
                    ));
                    $penalty = $overduePrincipal * ($penaltyRate / 100 / 365) * $daysOverdue;
                    if ($settings['min_amount'] > 0 && $penalty > 0 && $penalty < $settings['min_amount']) {
                        $penalty = $settings['min_amount'];
                    }
                    if ($settings['max_amount'] > 0 && $penalty > $settings['max_amount']) {
                        $penalty = $settings['max_amount'];
                    }
                    if ($settings['cap_percent'] > 0 && $penalty > $overduePrincipal * $settings['cap_percent'] / 100) {
                        $penalty = $overduePrincipal * $settings['cap_percent'] / 100;
                    }
                    $penalty = round($penalty, 2);
                }
            }

            if ($penalty > $amount) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Payment does not cover the penalty of ' . number_format($penalty, 2) . '.'];
            }

            $remaining = round($amount - $penalty, 2);

            /* 2 ── allocate principal/interest per schedule row ────── */
            $paidPrincipal = 0.0;
            $paidInterest  = 0.0;
            $allocations = [];

            foreach ($unpaid as $r) {
                if ($remaining <= 0) break;
                $pid = (int)$r['schedule_id'];
                $pDue = (float)$r['principal_due'] - (float)$r['principal_paid'];
                $iDue = (float)$r['interest_due'] - (float)$r['interest_paid'];
                $need = round($pDue + $iDue, 2);

                if ($remaining >= $need) {
                    $aP = $pDue;
                    $aI = $iDue;
                    $newStatus = 'paid';
                } else {
                    // interest first
                    $aI = min($iDue, $remaining);
                    $aP = min($pDue, $remaining - $aI);
                    $newStatus = 'partial';
                    if ($remaining >= $iDue + $pDue) $newStatus = 'paid';
                }

                $paidPrincipal += $aP;
                $paidInterest  += $aI;
                $remaining = round($remaining - $aP - $aI, 2);

                $upd = $conn->prepare(
                    "UPDATE repayment_schedule
                     SET principal_paid = principal_paid + ?, interest_paid = interest_paid + ?,
                         total_paid = principal_paid + interest_paid + penalty_paid,
                         payment_date = ?, status = ?
                     WHERE schedule_id = ?"
                );
                $upd->bind_param('ddssi', $aP, $aI, $payDate, $newStatus, $pid);
                $upd->execute();

                if ($aP > 0 || $aI > 0) {
                    $allocations[] = [$pid, $aP, $aI];
                }
            }

            /* 3 ── collection record ───────────────────────────────── */
            $outstanding = LoanService::outstanding($loanId);
            $balanceBefore = round($outstanding + $penalty, 2);
            $balanceAfter = max(0, round($balanceBefore - $amount, 2));
            $paymentCode = 'PAY' . date('YmdHis') . rand(10, 99);

            $coll = $conn->prepare(
                "INSERT INTO collection_transactions (payment_code, loan_id, customer_id, amount,
                    payment_date, payment_method, reference_number, received_by, principal_amount,
                    interest_amount, penalty_amount, balance_before, balance_after, income_recorded)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)"
            );
            $coll->bind_param(
                'siidsssidddds',
                $paymentCode, $loanId, $loan['customer_id'], $amount,
                $payDate, $method, $reference, $receivedBy, $paidPrincipal,
                $paidInterest, $penalty, $balanceBefore, $balanceAfter
            );
            $coll->execute();
            $collectionId = $coll->insert_id;

            /* 4 ── allocation rows ─────────────────────────────────── */
            $allocStmt = $conn->prepare(
                "INSERT INTO repayment_allocations (collection_id, schedule_id, allocated_principal, allocated_interest, allocated_penalty)
                 VALUES (?, ?, ?, ?, 0)"
            );
            foreach ($allocations as [$pid, $aP, $aI]) {
                $allocStmt->bind_param('iidd', $collectionId, $pid, $aP, $aI);
                $allocStmt->execute();
            }

            /* 5 ── payments ledger ─────────────────────────────────── */
            $payStmt = $conn->prepare(
                "INSERT INTO payments (payment_code, collection_id, loan_id, customer_id, amount,
                    principal_amount, interest_amount, penalty_amount, payment_date, payment_method,
                    reference_number, received_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $payStmt->bind_param(
                'siiiddddsssi',
                $paymentCode, $collectionId, $loanId, $loan['customer_id'], $amount,
                $paidPrincipal, $paidInterest, $penalty, $payDate, $method,
                $reference, $receivedBy
            );
            $payStmt->execute();

            /* 6 ── income booking (interest + penalty) ─────────────── */
            self::bookIncome($conn, $loan, $collectionId, $paidInterest, $penalty, $payDate, $receivedBy);

            /* 7 ── loan completion check ───────────────────────────── */
            $newStatus = LoanService::refreshLoanStatus($loanId);

            $conn->commit();

            NotificationService::send(
                (int)$receivedBy,
                'Payment recorded',
                'Payment of ' . number_format($amount, 2) . ' recorded for loan ' . $loan['loan_code'] .
                (in_array($newStatus, ['completed', 'active']) ? ' (' . $newStatus . ')' : ''),
                'loan-details.php?id=' . $loanId
            );

            logAudit($receivedBy, 'RECORD_COLLECTION', 'collection_transactions', $collectionId, null, [
                'loan_id' => $loanId, 'amount' => $amount, 'principal' => $paidPrincipal,
                'interest' => $paidInterest, 'penalty' => $penalty,
            ]);

            return [
                'ok' => true,
                'collection_id' => $collectionId,
                'payment_code'  => $paymentCode,
                'penalty'      => $penalty,
                'interest'     => $paidInterest,
                'principal'    => $paidPrincipal,
                'balance_after' => $balanceAfter,
            ];
        } catch (\Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Payment recording failed: ' . $e->getMessage()];
        }
    }

    /**
     * Create verified income rows for interest and penalty components.
     */
    private static function bookIncome($conn, array $loan, int $collectionId, float $interest, float $penalty, string $date, int $createdBy): void
    {
        $customerId = (int)$loan['customer_id'];

        $custStmt = $conn->prepare("SELECT first_name, last_name, phone_number FROM customers WHERE customer_id = ?");
        $custStmt->bind_param('i', $customerId);
        $custStmt->execute();
        $customer = $custStmt->get_result()->fetch_assoc() ?: ['first_name' => '', 'last_name' => '', 'phone_number' => ''];

        $categoryStmt = $conn->prepare(
            "INSERT INTO income_categories (category_code, category_name, is_active)
             VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE category_name = VALUES(category_name)"
        );

        $map = [
            'Interest Income' => ['INC-INTEREST', $interest],
            'Penalty Income'  => ['INC-PENALTY', $penalty],
        ];

        foreach ($map as $catName => [$code, $component]) {
            if ($component <= 0) continue;
            $categoryStmt->bind_param('ss', $code, $catName);
            $categoryStmt->execute();
            $catId = $conn->insert_id === 0 ? self::categoryIdByCode($conn, $code) : $conn->insert_id;

            $incomeCode = 'INC-COL-' . $collectionId . '-' . rand(100, 999);
            $stmt = $conn->prepare(
                "INSERT INTO income (income_code, category_id, income_date, amount, description,
                    payment_method, reference_number, received_from, received_first_name, received_last_name,
                    loan_id, customer_id, status, created_by)
                 VALUES (?, ?, ?, ?, ?, 'loan_repayment', ?, ?, ?, ?, ?, ?, 'verified', ?)"
            );
            $desc = $catName . ' from ' . ($customer['first_name'] . ' ' . $customer['last_name']) . ' — ' . ($loan['loan_code'] ?? '');
            $ref = 'COL-' . $collectionId . '-' . rand(100, 999);
            $receivedFrom = trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
            $cFirst = $customer['first_name'] ?? '';
            $cLast = $customer['last_name'] ?? '';
            $stmt->bind_param(
                'sisdsssssiii',
                $incomeCode, $catId, $date, $component, $desc, $ref,
                $receivedFrom, $cFirst, $cLast,
                $loan['loan_id'], $customerId, $createdBy
            );
            $stmt->execute();
        }
    }

    private static function categoryIdByCode($conn, string $code): int
    {
        $stmt = $conn->prepare("SELECT category_id FROM income_categories WHERE category_code = ?");
        $stmt->bind_param('s', $code);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (int)($row['category_id'] ?? 0);
    }

    /* ── read helpers ─────────────────────────────────────────────── */

    public static function recent(int $limit = 10): array
    {
        global $conn;
        $sql = "SELECT ct.*, c.first_name, c.last_name, l.loan_code
                FROM collection_transactions ct
                JOIN customers c ON c.customer_id = ct.customer_id
                JOIN loans l ON l.loan_id = ct.loan_id
                ORDER BY ct.collection_id DESC LIMIT " . (int)$limit;
        return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    }

    public static function getByLoan(int $loanId): array
    {
        global $conn;
        $stmt = $conn->prepare(
            "SELECT * FROM collection_transactions WHERE loan_id = ? ORDER BY collection_id DESC"
        );
        $stmt->bind_param('i', $loanId);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public static function getById(int $collectionId): ?array
    {
        global $conn;
        $stmt = $conn->prepare("SELECT * FROM collection_transactions WHERE collection_id = ?");
        $stmt->bind_param('i', $collectionId);
        $stmt->execute();
        $res = $stmt->get_result();
        return $res->fetch_assoc() ?: null;
    }

    public static function todayTotal(): float
    {
        global $conn;
        $row = $conn->query("SELECT COALESCE(SUM(amount), 0) AS t FROM collection_transactions WHERE payment_date = CURDATE()")->fetch_assoc();
        return (float)($row['t'] ?? 0);
    }

    public static function monthTotal(): float
    {
        global $conn;
        $row = $conn->query(
            "SELECT COALESCE(SUM(amount), 0) AS t FROM collection_transactions WHERE YEAR(payment_date) = YEAR(CURDATE()) AND MONTH(payment_date) = MONTH(CURDATE())"
        )->fetch_assoc();
        return (float)($row['t'] ?? 0);
    }
}