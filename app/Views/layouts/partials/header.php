<?php
use App\Core\Auth;

$headerVariant = $headerVariant ?? 'solid';
$navCategories = header_categories();
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$isActive = static fn (string $prefix): bool => $prefix === '/' ? $currentPath === '/' : str_starts_with($currentPath, $prefix);
$headerUser = Auth::user();
$canAdmin = $headerUser !== null && (Auth::can('report.view') || Auth::can('menu.manage') || Auth::can('booking.manage') || Auth::can('order.manage'));
?>
<header class="ra-header" id="raHeader" data-variant="<?= e($headerVariant) ?>">
    <div class="ra-header__bar container-ra">
        <a class="ra-brand" href="<?= url('/') ?>" aria-label="R&amp;A — Nhà hàng Việt — trang chủ">
            <img class="ra-brand__mark" src="<?= asset('images/logo-mark.png') ?>" alt="" width="48" height="48">
            <span class="ra-brand__type">
                <span class="ra-brand__name">R&amp;A</span>
                <span class="ra-brand__tag">Nhà hàng Việt</span>
            </span>
        </a>

        <nav class="ra-nav" aria-label="Điều hướng chính">
            <a class="ra-nav__link" href="<?= url('/') ?>" <?= $isActive('/') ? 'aria-current="page"' : '' ?>>Trang chủ</a>
            <div class="ra-dropdown" data-ra-dropdown>
                <button class="ra-nav__link ra-dropdown__toggle" type="button" aria-expanded="false" aria-controls="raMenuDropdown" <?= ($isActive('/menu') || $isActive('/combos')) ? 'data-current="true"' : '' ?>>
                    Thực đơn <i data-lucide="chevron-down" aria-hidden="true"></i>
                </button>
                <div class="ra-dropdown__panel" id="raMenuDropdown">
                    <div class="ra-dropdown__col">
                        <span class="ra-dropdown__title">Theo nhóm món</span>
                        <?php foreach ($navCategories as $category): ?>
                            <a href="<?= url('/menu?category=' . (int) $category['id']) ?>"><?= e($category['name']) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <div class="ra-dropdown__col">
                        <span class="ra-dropdown__title">Khám phá</span>
                        <a href="<?= url('/menu') ?>">Tất cả món</a>
                        <a href="<?= url('/combos') ?>">Combo bàn &amp; tiệc</a>
                        <a href="<?= url('/ai') ?>">Hỏi AI nên ăn gì</a>
                    </div>
                </div>
            </div>
            <a class="ra-nav__link" href="<?= url('/bookings/create') ?>" <?= $isActive('/bookings/create') ? 'aria-current="page"' : '' ?>>Đặt bàn/tiệc</a>
            <a class="ra-nav__link ra-nav__link--ai" href="<?= url('/ai') ?>" <?= $isActive('/ai') ? 'aria-current="page"' : '' ?>><i data-lucide="sparkles" aria-hidden="true"></i> Trợ lý AI</a>
        </nav>

        <div class="ra-header__actions">
            <button class="ra-icon-btn" type="button" data-ra-search-toggle aria-label="Tìm món" aria-controls="raSearchPanel" aria-expanded="false">
                <i data-lucide="search" aria-hidden="true"></i>
            </button>
            <?php if ($headerUser === null): ?>
                <a class="ra-header__link" href="<?= url('/login') ?>">Đăng nhập</a>
            <?php else: ?>
                <div class="ra-dropdown ra-account" data-ra-dropdown>
                    <button class="ra-icon-btn ra-account__toggle" type="button" aria-expanded="false" aria-controls="raAccountMenu" aria-label="Tài khoản của <?= e(current_user_name()) ?>">
                        <span class="ra-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(current_user_name(), 0, 1))) ?></span>
                    </button>
                    <div class="ra-dropdown__panel ra-dropdown__panel--right" id="raAccountMenu">
                        <div class="ra-dropdown__col">
                            <span class="ra-dropdown__title"><?= e(current_user_name()) ?></span>
                            <a href="<?= url('/bookings') ?>">Đặt bàn của tôi</a>
                            <a href="<?= url('/ai/history') ?>">Lịch sử tư vấn AI</a>
                            <a href="<?= url('/profile') ?>">Hồ sơ</a>
                            <?php if ($canAdmin): ?><a href="<?= url('/admin') ?>">Trang quản trị</a><?php endif; ?>
                            <form action="<?= url('/logout') ?>" method="post">
                                <?= csrf_field() ?>
                                <button type="submit" class="ra-dropdown__button">Đăng xuất</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <button class="btn-ra btn-ra--sm btn-ra--ai-pill" type="button" data-ai-open-drawer aria-label="Mở Trợ lý AI">
                <i data-lucide="sparkles" aria-hidden="true"></i> <span>Chat AI</span>
            </button>
            <a class="btn-ra btn-ra--sm ra-header__cta" href="<?= url('/bookings/create') ?>">
                <i data-lucide="calendar-plus" aria-hidden="true"></i> <span>Đặt bàn</span>
            </a>
            <button class="ra-icon-btn ra-menu-toggle" type="button" data-ra-menu-toggle aria-label="Mở menu" aria-controls="raMobileMenu" aria-expanded="false">
                <i data-lucide="menu" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <div class="ra-search" id="raSearchPanel" hidden>
        <form class="ra-search__form container-ra" action="<?= url('/menu') ?>" method="get" role="search">
            <label class="visually-hidden" for="raSearchInput">Tìm món trong thực đơn</label>
            <i data-lucide="search" aria-hidden="true"></i>
            <input id="raSearchInput" name="q" type="search" placeholder="Tìm phở, bún, lẩu, combo..." autocomplete="off">
            <button class="btn-ra btn-ra--sm" type="submit">Tìm</button>
        </form>
    </div>

    <div class="ra-mobile" id="raMobileMenu" hidden>
        <nav class="ra-mobile__nav container-ra" aria-label="Menu di động">
            <a href="<?= url('/') ?>">Trang chủ</a>
            <a href="<?= url('/menu') ?>">Thực đơn</a>
            <a href="<?= url('/combos') ?>">Combo bàn &amp; tiệc</a>
            <a href="<?= url('/bookings/create') ?>">Đặt bàn/tiệc</a>
            <a href="<?= url('/ai') ?>">Tư vấn AI</a>
            <?php if ($headerUser === null): ?>
                <a href="<?= url('/login') ?>">Đăng nhập</a>
                <a href="<?= url('/register') ?>">Đăng ký</a>
            <?php else: ?>
                <a href="<?= url('/bookings') ?>">Đặt bàn của tôi</a>
                <a href="<?= url('/ai/history') ?>">Lịch sử tư vấn AI</a>
                <a href="<?= url('/profile') ?>">Hồ sơ</a>
                <?php if ($canAdmin): ?><a href="<?= url('/admin') ?>">Trang quản trị</a><?php endif; ?>
            <?php endif; ?>
        </nav>
    </div>
</header>
