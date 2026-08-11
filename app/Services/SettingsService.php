<?php
namespace App\Services;

/**
 * MICROFINANCE SYSTEM — system_settings key/value store
 */
class SettingsService
{
    public static function get(string $key, $default = null)
    {
        global $conn;
        $stmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
        if (!$stmt) return $default;
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            return $row['setting_value'] !== '' ? $row['setting_value'] : $default;
        }
        return $default;
    }

    public static function set(string $key, string $value, ?string $description = null, ?int $updatedBy = null): bool
    {
        global $conn;
        if ($description === null) {
            $description = $key;
        }
        $stmt = $conn->prepare(
            "INSERT INTO system_settings (setting_key, setting_value, description, updated_by)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), description = VALUES(description), updated_by = VALUES(updated_by)"
        );
        if (!$stmt) return false;
        $stmt->bind_param('sssi', $key, $value, $description, $updatedBy);
        return $stmt->execute();
    }

    public static function all(): array
    {
        global $conn;
        $out = [];
        $res = $conn->query("SELECT setting_key, setting_value, description FROM system_settings ORDER BY setting_key");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $out[$row['setting_key']] = $row;
            }
        }
        return $out;
    }

    /**
     * Aggregate penalty configuration as a flat array.
     */
    public static function penalty(): array
    {
        return [
            'enabled'              => (int)self::get('penalty_enabled', 1),
            'rate'                 => (float)self::get('default_penalty_rate', 5),
            'grace'                => (int)self::get('penalty_grace_period', 7),
            'auto'                 => (int)self::get('auto_calculate_penalty', 1),
            'method'               => self::get('penalty_calculation_method', 'daily'),
            'min_amount'           => (float)self::get('minimum_penalty_amount', 0),
            'max_amount'           => (float)self::get('maximum_penalty_amount', 0),
            'cap_percent'          => (float)self::get('penalty_cap_percentage', 0),
        ];
    }

    public static function currency(): string
    {
        return (string)self::get('currency', 'TZS');
    }
}