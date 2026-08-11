<?php
namespace App\Core;

/**
 * MICROFINANCE SYSTEM — Display helpers
 */
class Helpers
{
    public static function e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }

    public static function money($amount, int $decimals = 2): string
    {
        return number_format((float)($amount ?? 0), $decimals);
    }

    public static function moneyShort($amount): string
    {
        $n = (float)($amount ?? 0);
        $abs = abs($n);
        if ($abs >= 1000000000) return rtrim(rtrim(number_format($n / 1000000000, 2), '0'), '.') . 'B';
        if ($abs >= 1000000)   return rtrim(rtrim(number_format($n / 1000000, 2), '0'), '.') . 'M';
        if ($abs >= 1000)      return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
        return self::money($n, 0);
    }

    public static function number($value): string
    {
        return number_format((float)($value ?? 0));
    }

    public static function percent($value): string
    {
        return rtrim(rtrim(number_format((float)($value ?? 0) * 100, 2), '0'), '.') . '%';
    }

    public static function dateFmt($date, string $format = 'd M Y'): string
    {
        if (empty($date)) return '—';
        $ts = strtotime((string)$date);
        return $ts ? date($format, $ts) : '—';
    }

    public static function dateTimeFmt($date): string
    {
        if (empty($date)) return '—';
        $ts = strtotime((string)$date);
        return $ts ? date('d M Y H:i', $ts) : '—';
    }

    public static function initials(string $first, string $last = '', string $n = ''): string
    {
        $out = '';
        foreach ([$first, $last, $n] as $part) {
            $part = trim((string)$part);
            if ($part !== '') $out .= mb_strtoupper(mb_substr($part, 0, 1));
            if (mb_strlen($out) >= 2) break;
        }
        return $out !== '' ? $out : 'U';
    }

    public static function roleLabel(string $role): string
    {
        return str_replace('_', ' ', ucwords(str_replace('_', ' ', $role)));
    }

    /**
     * Generic status badge. Colors: gray, teal, green, red, amber, blue.
     */
    public static function badge(string $status): string
    {
        $map = [
            'active'      => ['teal', 'Active'],
            'completed'   => ['green', 'Completed'],
            'defaulted'   => ['red', 'Defaulted'],
            'written_off' => ['gray', 'Written Off'],
            'rejected'    => ['red', 'Rejected'],
            'pending'     => ['amber', 'Pending'],
            'approved'    => ['green', 'Approved'],
            'disbursed'   => ['blue', 'Disbursed'],
            'analyzed'    => ['blue', 'Analyzed'],
            'paid'        => ['green', 'Paid'],
            'partial'     => ['amber', 'Partial'],
            'overdue'     => ['red', 'Overdue'],
            'verified'    => ['green', 'Verified'],
            'reconciled'  => ['teal', 'Reconciled'],
            'present'     => ['green', 'Present'],
            'absent'      => ['red', 'Absent'],
            'late'        => ['amber', 'Late'],
            'leave'       => ['blue', 'Leave'],
            'holiday'     => ['gray', 'Holiday'],
            'high'        => ['red', 'High'],
            'medium'      => ['amber', 'Medium'],
            'low'         => ['green', 'Low'],
            'for'         => ['green', 'For'],
            'against'     => ['red', 'Against'],
            'processed'   => ['blue', 'Processed'],
            'suspended'   => ['amber', 'Suspended'],
            'terminated'  => ['red', 'Terminated'],
            'inactive'    => ['gray', 'Inactive'],
            'married'     => ['teal', 'Married'],
            'single'      => ['gray', 'Single'],
            'divorced'    => ['amber', 'Divorced'],
            'widowed'     => ['gray', 'Widowed'],
            'male'        => ['blue', 'Male'],
            'female'      => ['teal', 'Female'],
            'other'       => ['gray', 'Other'],
        ];

        $key = strtolower(trim((string)$status));
        $c = $map[$key] ?? ['gray', ucwords(str_replace('_', ' ', $key))];

        return '<span class="badge badge-' . $c[0] . '">' . self::e($c[1]) . '</span>';
    }
}