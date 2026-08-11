<?php
/**
 * MICROFINANCE SYSTEM — Application bootstrap & autoloader
 *
 * Resolution rules (kept deliberately simple, matching app/ layout):
 *   App\Core\Helpers       -> app/Core/Helpers.php
 *   App\Services\LoanSvc   -> app/Services/LoanSvc.php
 *   Helpers                -> app/Core/Helpers.php
 *   LoanService            -> app/Services/LoanService.php
 */
if (defined('APP_BOOTSTRAPPED')) {
    return;
}

spl_autoload_register(function (string $class): void {
    $base = __DIR__;

    if (strpos($class, 'App\\') === 0) {
        $rel = substr($class, 4);
        $fqcn = $class;
    } else {
        // Plain class names: map Helpers -> Core, everything else -> Services
        if ($class === 'Helpers') {
            $rel = 'Core\\Helpers';
        } else {
            $rel = 'Services\\' . $class;
        }
        $fqcn = 'App\\' . $rel;
    }

    $path = $base . '/' . str_replace('\\', '/', $rel) . '.php';
    if (!is_file($path)) {
        return;
    }
    require_once $path;

    // Pages call classes unqualified (Helpers, SettingsService, …); the classes
    // live under App\Core / App\Services — expose a root-namespace alias.
    if (!class_exists($class, false) && class_exists($fqcn, false)) {
        class_alias($fqcn, $class);
    }
});

define('APP_BOOTSTRAPPED', true);