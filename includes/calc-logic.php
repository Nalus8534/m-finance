<?php
/**
 * MICROFINANCE SYSTEM — shared loan preview logic (page + AJAX calculator).
 *
 * The calculator treats the entered interest rate as a PER-PERIOD rate that
 * matches the selected repayment frequency (monthly / weekly / bi-weekly).
 * Fees (processing + insurance) are computed and reported alongside the
 * amortization figures. Returns null when inputs are incomplete.
 */
function computeLoanPreview(
    float $principal,
    float $rate,
    int $term,
    string $method,
    string $frequency,
    ?string $startDate = null,
    float $processingVal = 0,
    string $processingType = 'percentage',
    float $insuranceVal = 0,
    string $insuranceType = 'percentage'
): ?array {
    if ($principal <= 0 || $rate < 0 || $term <= 0) return null;

    $mult = ['monthly' => 1, 'weekly' => 4, 'biweekly' => 2][$frequency] ?? 1;

    // LoanCalculator expects a monthly-based rate when $isRateMonthly=true;
    // convert the per-period rate so its internal periodicRate matches ours.
    // discount branch uses the annual-style formula => feed it rate*mult*12.
    $calcRate = $method === 'discount' ? $rate * $mult * 12 : $rate * $mult;

    $result = [
        'summary'  => LoanCalculator::summary($principal, $calcRate, $term, $method, $frequency, true),
        'schedule' => LoanCalculator::schedule($principal, $calcRate, $term, $method, $frequency, $startDate, true),
    ];

    $processingFee = $processingType === 'fixed' ? $processingVal : ($principal * $processingVal / 100);
    $insuranceFee  = $insuranceType === 'fixed' ? $insuranceVal : ($principal * $insuranceVal / 100);

    $result['fees'] = [
        'processing'      => round($processingFee, 2),
        'insurance'       => round($insuranceFee, 2),
        'total'           => round($processingFee + $insuranceFee, 2),
        'net_disbursed'   => round($principal - $processingFee - $insuranceFee, 2),
        'processing_type' => $processingType,
        'processing_val'  => $processingVal,
        'insurance_type'  => $insuranceType,
        'insurance_val'   => $insuranceVal,
    ];

    // Effective annual rate implied by the per-period rate.
    $pr = $rate / 100;
    $periodsPerYear = ['monthly' => 12, 'weekly' => 52, 'biweekly' => 26][$frequency] ?? 12;
    $result['effective_rate'] = (pow(1 + $pr, $periodsPerYear) - 1) * 100;

    return $result;
}