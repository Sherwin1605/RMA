<?php
use App\Core\Auth;
use App\Core\Flash;

$adminActive = $adminActive ?? 'dashboard';
$groups = [
    'Tổng quan' => [
        'dashboard' => ['/admin', 'layout-dashboard', 'Bảng điều khiển', 'report.view'],
        'reports' => ['/admin/reports', 'chart-line', 'Báo cáo', 'report.view'],
    ],
    'Thực đơn' => [
        'menu' => ['/admin/menu', 'utensils', 'Món ăn', 'menu.view'],
        'categories' => ['/admin/categories', 'folder-tree', 'Nhóm món', 'menu.manage'],
        'combos' => ['/admin/combos', 'package', 'Combo', 'menu.manage'],
    ],
    'Vận hành' => [
        'bookings' => ['/admin/bookings', 'calendar-check', 'Đặt bàn/tiệc', 'booking.view'],
        'ai_approvals' => ['/admin/ai-approvals', 'shield-check', 'Duyệt đặt bàn AI', 'booking.manage'],
        'orders' => ['/admin/orders', 'receipt', 'Đơn hàng', 'order.view'],
        'inventory' => ['/admin/inventory', 'boxes', 'Tồn kho', 'inventory.manage'],
    ],
    'Nhân sự' => [
        'staff' => ['/admin/staff', 'users', 'Nhân viên', 'staff.manage'],
        'shifts' => ['/admin/staff/shifts', 'clock', 'Phân công ca', 'staff.manage'],
    ],
    'Website' => [
        'settings' => ['/admin/settings', 'house', 'Nội dung trang chủ', 'homepage.manage'],
    ],
];
$activeLabel = 'Quản trị';
foreach ($groups as $items) {
    foreach ($items as $key => $item) {
        if ($key === $adminActive) {
            $activeLabel = $item[2];
        }
    }
}
$pageHeading = $title ?? $activeLabel;
$loadCharts = in_array($adminActive, ['dashboard', 'reports'], true);
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#ffffff">
    <meta name="robots" content="noindex">
    <title><?= e($pageHeading) ?> · R&amp;A Quản trị</title>
    <link rel="icon" href="<?= asset('images/favicon.png') ?>" type="image/png">
    <link rel="apple-touch-icon" href="<?= asset('images/apple-touch-icon.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Josefin+Sans:wght@300;400;600&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/components.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/theme-eva.css') ?>">
</head>
<body class="ra-body admin-body">
<a class="skip-link" href="#admin-content">Chuyển đến nội dung</a>
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        <a class="admin-brand" href="<?= url('/admin') ?>">
            <img src="<?= asset('images/logo-mark.png') ?>" alt="" width="40" height="40">
            <span><strong>R&amp;A</strong><small>Quản trị nhà hàng</small></span>
        </a>
        <nav class="admin-nav" aria-label="Điều hướng quản trị">
            <?php foreach ($groups as $groupLabel => $items): ?>
                <?php $visible = array_filter($items, static fn (array $i): bool => Auth::can($i[3])); ?>
                <?php if ($visible === []) { continue; } ?>
                <div class="admin-nav__group">
                    <span class="admin-nav__label"><?= e($groupLabel) ?></span>
                    <?php foreach ($visible as $key => [$href, $icon, $label]): ?>
                        <a class="admin-nav__link<?= $key === $adminActive ? ' is-active' : '' ?>" href="<?= url($href) ?>"<?= $key === $adminActive ? ' aria-current="page"' : '' ?>>
                            <i data-lucide="<?= e($icon) ?>" aria-hidden="true"></i><span><?= e($label) ?></span>
                            <?php if ($key === 'ai_approvals' && ($hitlCnt = pending_hitl_count()) > 0): ?>
                                <span class="admin-nav__badge"><?= $hitlCnt ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="admin-sidebar__foot">
            <span class="profile-avatar profile-avatar--sm" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(current_user_name() ?: 'A', 0, 1))) ?></span>
            <span><strong><?= e(current_user_name()) ?></strong><small><?= e(current_user_role()) ?></small></span>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <button class="admin-topbar__toggle" type="button" aria-controls="adminSidebar" aria-expanded="false" data-admin-toggle>
                <i data-lucide="menu" aria-hidden="true"></i><span class="visually-hidden">Mở menu quản trị</span>
            </button>
            <div class="admin-topbar__title">
                <span class="admin-topbar__crumb">Quản trị / <?= e($activeLabel) ?></span>
                <span class="admin-topbar__heading"><?= e($pageHeading) ?></span>
            </div>
            <div class="admin-topbar__actions">
                <a class="btn-ra btn-ra--ghost btn-ra--sm" href="<?= url('/') ?>"><i data-lucide="external-link" aria-hidden="true"></i> Xem website</a>
                <form method="post" action="<?= url('/logout') ?>">
                    <?= csrf_field() ?>
                    <button class="btn-ra btn-ra--outline btn-ra--sm" type="submit"><i data-lucide="log-out" aria-hidden="true"></i> Đăng xuất</button>
                </form>
            </div>
        </header>

        <?php $flashes = Flash::all(); ?>
        <?php if ($flashes !== []): ?>
            <div class="admin-flash" role="status" aria-live="polite">
                <?php foreach ($flashes as $type => $message): ?>
                    <?php if ($type === 'errors'): ?>
                        <div class="alert-ra alert-ra--error">
                            <i data-lucide="alert-circle" aria-hidden="true"></i>
                            <div><strong>Vui lòng kiểm tra lại:</strong>
                                <ul><?php foreach ((array) $message as $messages): ?><?php foreach ((array) $messages as $line): ?><li><?= e((string) $line) ?></li><?php endforeach; ?><?php endforeach; ?></ul>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php $variant = ['success' => 'success', 'error' => 'error', 'danger' => 'error', 'warning' => 'warn', 'info' => 'info'][$type] ?? 'info'; ?>
                        <div class="alert-ra alert-ra--<?= e($variant) ?>"><?= e(is_array($message) ? implode(' ', $message) : (string) $message) ?></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <main class="admin-content" id="admin-content">
            <?= $content ?>
        </main>
    </div>
</div>

<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/lucide.min.js') ?>"></script>
<?php if ($loadCharts): ?>
    <script src="<?= asset('vendor/chartjs/chart.umd.min.js') ?>"></script>
<?php endif; ?>
<script src="<?= asset('js/app.js') ?>"></script>
<script>
(function () {
    if (window.lucide) window.lucide.createIcons();
    var btn = document.querySelector('[data-admin-toggle]');
    var side = document.getElementById('adminSidebar');
    if (btn && side) btn.addEventListener('click', function () {
        var open = side.classList.toggle('is-open');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
})();
</script>
</body>
</html>
