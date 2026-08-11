<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/menu-config.php';

$userRole = $_SESSION['role'] ?? '';
$nav = navForRole($userRole);
$currentFile = basename($_SERVER['PHP_SELF'] ?? '');
?>
<div class="sidebar-brand">
    <div class="brand-name">Microfinance System</div>
</div>

<div class="sidebar-scroll">
    <?php
    $activeFor = function (array $item) use ($currentFile): bool {
        return $item['url'] === $currentFile;
    };
    foreach ($nav as $section => $items):
        ?>
        <div class="nav-section-label"><?php echo Helpers::e($section); ?></div>
        <?php foreach ($items as $item): ?>
            <a href="<?php echo Helpers::e($item['url']); ?>"
               class="nav-link <?php echo $activeFor($item) ? 'active' : ''; ?>">
                <i class="<?php echo Helpers::e($item['icon']); ?>"></i>
                <span><?php echo Helpers::e($item['label']); ?></span>
            </a>
        <?php endforeach; ?>
    <?php endforeach; ?>
</div>