<?php
namespace App\Services;

/**
 * MICROFINANCE SYSTEM — Loan mathematics (single source of truth)
 *
 * Methods: flat, declining (EMI), discount (interest deducted upfront).
 * Frequencies: monthly, weekly (term*4), biweekly (term*2).
 */
class LoanCalculator
{
    /**
     * Build a repayment schedule.
     *
     * @param float  $principal
     * @param float  $rate        annual rate (percent) — or monthly rate if $isRateMonthly
     * @param int    $term        months
     * @param string $method      flat|declining|discount
     * @param string $frequency   monthly|weekly|biweekly
     * @param string $startDate   Y-m-d
     * @param bool   $isRateMonthly
     *
     * @return array<int,array{installment_number:int,due_date:string,principal_due:float,interest_due:float,total_due:float}>
     */
    public static function schedule(
        float $principal,
        float $rate,
        int $term,
        string $method = 'declining',
        string $frequency = 'monthly',
        ?string $startDate = null,
        bool $isRateMonthly = false
    ): array {
        $rows = [];
        if ($principal <= 0 || $rate < 0 || $term <= 0) return $rows;

        $start = $startDate ?: date('Y-m-d');
        $totalInstallments = self::installmentCount($term, $frequency);

        $monthlyRate = $isRateMonthly ? $rate / 100 : ($rate / 100) / 12;
        $periodicRate = self::periodicRate($monthlyRate, $frequency);

        $interestTotal = 0.0;
        if ($method === 'flat') {
            $interestPer = $principal * $periodicRate;
            $principalPer = $principal / $totalInstallments;
            for ($i = 1; $i <= $totalInstallments; $i++) {
                $pr = $i === $totalInstallments ? $principal - $principalPer * ($totalInstallments - 1) : $principalPer;
                $int = $i === $totalInstallments ? round($interestPer, 2) : $interestPer;
                if ($i === $totalInstallments) {
                    // clear any rounding residue
                    $interestTotal += $int;
                }
                $rows[] = [
                    'installment_number' => $i,
                    'due_date'           => self::dueDate($start, $i, $frequency),
                    'principal_due'      => round($pr, 2),
                    'interest_due'       => round($int, 2),
                    'total_due'          => round($pr + $int, 2),
                ];
            }
        } elseif ($method === 'declining') {
            if ($periodicRate <= 0) {
                $emi = $principal / $totalInstallments;
                $balance = $principal;
                for ($i = 1; $i <= $totalInstallments; $i++) {
                    $pr = $i === $totalInstallments ? $balance : $emi;
                    $balance = max(0, $balance - $pr);
                    $rows[] = [
                        'installment_number' => $i,
                        'due_date'           => self::dueDate($start, $i, $frequency),
                        'principal_due'      => round($pr, 2),
                        'interest_due'       => 0.0,
                        'total_due'          => round($pr, 2),
                    ];
                }
                return $rows;
            }
            $emi = ($principal * $periodicRate * pow(1 + $periodicRate, $totalInstallments))
                 / (pow(1 + $periodicRate, $totalInstallments) - 1);
            $balance = $principal;
            for ($i = 1; $i <= $totalInstallments; $i++) {
                $interest = $balance * $periodicRate;
                if ($i === $totalInstallments) {
                    $pr = $balance;
                    $interest = round($emi - $pr, 2);
                    if ($interest < 0.01) $interest = 0.01;
                } else {
                    $pr = min($balance, $emi - $interest);
                }
                $balance = max(0, $balance - $pr);
                $rows[] = [
                    'installment_number' => $i,
                    'due_date'           => self::dueDate($start, $i, $frequency),
                    'principal_due'      => round($pr, 2),
                    'interest_due'       => round($interest, 2),
                    'total_due'          => round($pr + $interest, 2),
                ];
            }
        } else { // discount — interest is deducted upfront, installments are principal-only
            $interestTotal = $principal * ($rate / 100) * ($term / 12);
            $principalPer = $principal / $totalInstallments;
            for ($i = 1; $i <= $totalInstallments; $i++) {
                $pr = $i === $totalInstallments ? $principal - $principalPer * ($totalInstallments - 1) : $principalPer;
                $rows[] = [
                    'installment_number' => $i,
                    'due_date'           => self::dueDate($start, $i, $frequency),
                    'principal_due'      => round($pr, 2),
                    'interest_due'       => 0.0,
                    'total_due'          => round($pr, 2),
                ];
            }
            // Interest portion must be "paid" on schedule row 0 for reporting:
            if ($rows) {
                $rows[0]['interest_due'] = round($interestTotal, 2);
                $rows[0]['total_due']    = round($rows[0]['principal_due'] + $interestTotal, 2);
            }
        }

        return $rows;
    }

    /**
     * Summary figures for a loan.
     *
     * @return array{total_interest:float,total_payable:float,installments:int,installment:float}
     */
    public static function summary(
        float $principal,
        float $rate,
        int $term,
        string $method = 'declining',
        string $frequency = 'monthly',
        bool $isRateMonthly = false
    ): array {
        $rows = self::schedule($principal, $rate, $term, $method, $frequency, null, $isRateMonthly);
        $totalInterest = 0.0;
        $totalPayable = 0.0;
        foreach ($rows as $r) {
            if ($method !== 'discount') {
                $totalInterest += $r['interest_due'];
            } else {
                $totalInterest = $principal * ($rate / 100) * ($term / 12);
            }
            $totalPayable += $r['total_due'];
        }
        // discount: total payable = principal (interest already deducted)
        if ($method === 'discount') {
            $totalPayable = $principal;
        }
        $count = count($rows);
        return [
            'total_interest' => round($totalInterest, 2),
            'total_payable'  => round($totalPayable, 2),
            'installments'   => $count,
            'installment'    => $count > 0 ? round($totalPayable / $count, 2) : 0.0,
        ];
    }

    /* ── internals ─────────────────────────────────────────────── */

    public static function installmentCount(int $term, string $frequency = 'monthly'): int
    {
        switch ($frequency) {
            case 'weekly':   return $term * 4;
            case 'biweekly': return $term * 2;
            default:         return $term;
        }
    }

    private static function periodicRate(float $monthlyRate, string $frequency): float
    {
        switch ($frequency) {
            case 'weekly':   return $monthlyRate / 4;
            case 'biweekly': return $monthlyRate / 2;
            default:         return $monthlyRate;
        }
    }

    private static function dueDate(string $start, int $i, string $frequency): string
    {
        $ts = strtotime($start);
        switch ($frequency) {
            case 'weekly':   return date('Y-m-d', strtotime('+' . ($i * 7) . ' days', $ts));
            case 'biweekly': return date('Y-m-d', strtotime('+' . ($i * 14) . ' days', $ts));
            default:         return date('Y-m-d', strtotime('+' . $i . ' months', $ts));
        }
    }
}