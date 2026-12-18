<?php
use App\Core\Flash;

$isHome = ($bodyClass ?? '') === 'home-lacaph';
$headerVariant = 'solid'; // header luôn nền riêng, ảnh không chạy dưới header
$pageTitle = isset($title) && $title !== '' ? $title . ' · R&A' : 'R&A — Nhà hàng Việt truyền thống';
?>
<!doctype html>
<html lang="vi" class="<?= e($bodyClass ?? '') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#ffffff">
    <meta name="description" content="<?= e($metaDescription ?? 'R&A — nhà hàng Việt truyền thống ấm cúng. Thực đơn, combo, đặt bàn/tiệc trực tuyến và tư vấn thực đơn bằng AI.') ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" href="<?= asset('images/favicon.png') ?>" type="image/png">
    <link rel="apple-touch-icon" href="<?= asset('images/apple-touch-icon.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Josefin+Sans:wght@300;400;600&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/components.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/site.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/theme-eva.css') ?>">
</head>
<body class="ra-body <?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#content">Chuyển đến nội dung</a>

<?php require __DIR__ . '/partials/header.php'; ?>

<?php $flashes = Flash::all(); ?>
<?php if ($flashes !== []): ?>
    <div class="ra-flash" role="status" aria-live="polite">
        <?php foreach ($flashes as $type => $message): ?>
            <?php if ($type === 'errors'): ?>
                <div class="alert-ra alert-ra--error" data-flash>
                    <i data-lucide="alert-circle" aria-hidden="true"></i>
                    <div>
                        <strong>Vui lòng kiểm tra lại:</strong>
                        <ul>
                            <?php foreach ((array) $message as $messages): ?>
                                <?php foreach ((array) $messages as $line): ?>
                                    <li><?= e((string) $line) ?></li>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <button type="button" class="ra-flash__close" aria-label="Đóng thông báo" data-flash-close>&times;</button>
                </div>
            <?php else: ?>
                <?php $kind = ['success' => 'success', 'danger' => 'error', 'error' => 'error', 'warning' => 'warn'][$type] ?? 'info'; ?>
                <div class="alert-ra alert-ra--<?= e($kind) ?>" data-flash>
                    <i data-lucide="<?= $kind === 'success' ? 'check-circle' : ($kind === 'error' ? 'alert-circle' : 'info') ?>" aria-hidden="true"></i>
                    <div><?= e((string) $message) ?></div>
                    <button type="button" class="ra-flash__close" aria-label="Đóng thông báo" data-flash-close>&times;</button>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<main id="content" class="ra-main" tabindex="-1">
    <?= $content ?>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<?php require dirname(__DIR__) . '/partials/ai-widget.php'; ?>

<!-- Bootstrap và Lucide tự host để giao diện/icon chạy cả khi không có mạng. -->
<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/lucide.min.js') ?>"></script>
<script>if (window.lucide) lucide.createIcons();</script>
<script src="<?= asset('js/header.js') ?>"></script>
<script src="<?= asset('js/motion.js') ?>"></script>
<?php if ($isHome): ?>
<script src="<?= asset('vendor/jquery/jquery-3.5.1.min.js') ?>"></script>
<script src="<?= asset('vendor/jquery/jquery.scrollify.min.js') ?>"></script>
<script src="<?= asset('js/scrollify-home.js') ?>"></script>
<?php endif; ?>
<?php if (!empty($loadCharts)): ?>
<script src="<?= asset('vendor/chartjs/chart.umd.min.js') ?>"></script>
<?php endif; ?>
<script src="<?= asset('js/app.js') ?>"></script>
<script src="<?= asset('js/ai-harness.js') ?>"></script>
</body>
</html>
