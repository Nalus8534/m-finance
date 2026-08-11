<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'manager']);

$page_title = 'Penalty Configuration';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $fields = [
            'penalty_enabled'            => '1',
            'default_penalty_rate'       => '0',
            'penalty_grace_period'       => '0',
            'auto_calculate_penalty'     => '1',
            'penalty_calculation_method' => 'daily',
            'minimum_penalty_amount'     => '0',
            'maximum_penalty_amount'     => '0',
            'penalty_cap_percentage'     => '0',
        ];
        foreach ($fields as $key => $default) {
            $value = isset($_POST[$key]) && $_POST[$key] !== '' ? trim((string)$_POST[$key]) : $default;
            if ($key === 'penalty_enabled' && !isset($_POST[$key])) $value = '0';
            if ($key === 'auto_calculate_penalty' && !isset($_POST[$key])) $value = '0';
            SettingsService::set($key, $value, null, currentUserId());
        }
        logAudit(currentUserId(), 'UPDATE_PENALTY_SETTINGS', 'system_settings');
        flash('success', 'Penalty configuration saved.');
        redirect('penalty-configuration.php');
    }

    if ($action === 'preset') {
        $presets = [
            'standard' => ['default_penalty_rate' => '5', 'penalty_grace_period' => '7', 'penalty_calculation_method' => 'daily', 'minimum_penalty_amount' => '1000'],
            'lenient'  => ['default_penalty_rate' => '3', 'penalty_grace_period' => '14', 'penalty_calculation_method' => 'daily', 'minimum_penalty_amount' => '500'],
            'strict'   => ['default_penalty_rate' => '8', 'penalty_grace_period' => '3', 'penalty_calculation_method' => 'daily', 'minimum_penalty_amount' => '2000'],
            'aggressive' => ['default_penalty_rate' => '10', 'penalty_grace_period' => '0', 'penalty_calculation_method' => 'monthly', 'minimum_penalty_amount' => '5000'],
        ];
        $name = $_POST['preset'] ?? '';
        if (isset($presets[$name])) {
            foreach ($presets[$name] as $key => $value) {
                SettingsService::set($key, $value);
            }
            flash('success', 'Preset "' . ucfirst($name) . '" applied.');
        }
        redirect('penalty-configuration.php');
    }
}

$p = SettingsService::penalty();
$enabled = $p['enabled'];
$auto = $p['auto'];
include 'includes/header.php';
?>

<div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="page-title mb-1">Penalty Configuration</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item active">Penalty Configuration</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-sliders me-2" style="color:var(--accent-600);"></i>Penalty Rules</h6></div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="save">
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="pen_en" name="penalty_enabled" value="1" <?php echo $enabled ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="pen_en">Enable penalty calculation</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="pen_auto" name="auto_calculate_penalty" value="1" <?php echo $auto ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="pen_auto">Auto-calculate penalty at payment time</label>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Default Penalty Rate (% p.a.)</label>
                            <input type="number" class="form-control" name="default_penalty_rate" step="0.01" min="0" value="<?php echo $p['rate']; ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Grace Period (days)</label>
                            <input type="number" class="form-control" name="penalty_grace_period" step="1" min="0" value="<?php echo $p['grace']; ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Calculation Method</label>
                            <select class="form-select" name="penalty_calculation_method">
                                <option value="daily" <?php echo $p['method'] === 'daily' ? 'selected' : ''; ?>>Daily accrual (rate/365)</option>
                                <option value="flat" <?php echo $p['method'] === 'flat' ? 'selected' : ''; ?>>Flat per month</option>
                                <option value="percentage" <?php echo $p['method'] === 'percentage' ? 'selected' : ''; ?>>Percentage</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Minimum Penalty (<?php echo Helpers::e(SettingsService::currency()); ?>)</label>
                            <input type="number" class="form-control" name="minimum_penalty_amount" step="0.01" min="0" value="<?php echo $p['min_amount']; ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Maximum Penalty (0 = unlimited)</label>
                            <input type="number" class="form-control" name="maximum_penalty_amount" step="0.01" min="0" value="<?php echo $p['max_amount']; ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Cap (% of overdue principal, 0 = off)</label>
                            <input type="number" class="form-control" name="penalty_cap_percentage" step="0.01" min="0" value="<?php echo $p['cap_percent']; ?>">
                        </div>
                    </div>

                    <div class="mt-4 d-flex justify-content-end gap-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>Save Configuration</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h6 class="card-title"><i class="fa-solid fa-wand-magic-sparkles me-2" style="color:var(--accent-600);"></i>Presets</h6></div>
            <div class="card-body">
                <p class="text-muted" style="font-size:.8rem;">Apply a ready-made policy, then fine-tune the fields on the left.</p>
                <div class="row g-2">
                    <?php
                    $presets = [
                        'standard'   => ['Standard',  '5% p.a. · 7-day grace · TZS 1,000 min'],
                        'lenient'    => ['Lenient',   '3% p.a. · 14-day grace · TZS 500 min'],
                        'strict'     => ['Strict',    '8% p.a. · 3-day grace · TZS 2,000 min'],
                        'aggressive' => ['Aggressive','10% p.a. · no grace · TZS 5,000 min'],
                    ];
                    foreach ($presets as $key => [$name, $desc]):
                        ?>
                        <div class="col-md-6">
                            <form method="post">
                                <input type="hidden" name="action" value="preset">
                                <input type="hidden" name="preset" value="<?php echo Helpers::e($key); ?>">
                                <button type="submit" class="btn btn-light border w-100 text-start h-100" data-confirm="Apply the '<?php echo $name; ?>' preset? This overwrites matching settings.">
                                    <strong class="d-block"><?php echo $name; ?></strong>
                                    <small class="text-muted"><?php echo Helpers::e($desc); ?></small>
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>