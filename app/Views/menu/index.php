<?php
$filters = $filters ?? ['q' => '', 'category' => 0, 'max_price' => 0, 'sort' => 'featured'];
$stats = $stats ?? ['items' => 0, 'combos' => 0, 'categories' => 0];
$page = (int) ($page ?? 1);
$pages = (int) ($pages ?? 1);
$total = (int) ($total ?? 0);
$query = static function (array $override) use ($filters): string {
    $params = array_filter(array_merge([
        'q' => $filters['q'],
        'category' => $filters['category'] ?: null,
        'max_price' => $filters['max_price'] > 0 ? (int) $filters['max_price'] : null,
        'sort' => $filters['sort'] !== 'featured' ? $filters['sort'] : null,
    ], $override), static fn ($v) => $v !== null && $v !== '' && $v !== 0);
    return url('/menu' . ($params ? '?' . http_build_query($params) : ''));
};
$heading = $activeCategory !== null ? (string) $activeCategory['name'] : 'Thực đơn R&A';
$priceOptions = [50000 => 'Dưới 50.000 ₫', 100000 => 'Dưới 100.000 ₫', 200000 => 'Dưới 200.000 ₫', 300000 => 'Dưới 300.000 ₫'];
?>
<section class="page-hero">
    <div class="page-hero__media"><img src="<?= asset('images/pages/menu-hero.webp') ?>" onerror="this.onerror=null;this.src='<?= asset('images/menu-hero.jpg') ?>'" alt="" width="1800" height="900"></div>
    <div class="container-ra">
        <span class="kicker kicker--light"><span class="kicker-index">01</span>Thực đơn</span>
        <h1 class="page-hero__title"><?= e($heading) ?></h1>
        <p class="page-hero__lead">Món nước, món chính, lẩu nướng, tráng miệng và đồ uống. Món nào cũng có mô tả, thời gian chế biến và giá rõ ràng.</p>
        <div class="page-hero__meta">
            <span><i data-lucide="utensils" aria-hidden="true"></i> <?= (int) $stats['items'] ?> món</span>
            <span><i data-lucide="layers" aria-hidden="true"></i> <?= (int) $stats['categories'] ?> nhóm món</span>
            <span><i data-lucide="users" aria-hidden="true"></i> <a href="<?= url('/combos') ?>" style="color:inherit"><?= (int) $stats['combos'] ?> combo bàn &amp; tiệc</a></span>
        </div>
    </div>
</section>

<section class="section-ra section-ra--tight">
    <div class="container-ra">
        <form class="menu-toolbar" action="<?= url('/menu') ?>" method="get" role="search">
            <div class="menu-toolbar__search">
                <label class="visually-hidden" for="menuQ">Tìm món</label>
                <i data-lucide="search" aria-hidden="true"></i>
                <input class="input-ra" id="menuQ" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Tìm phở, bún, lẩu...">
            </div>
            <?php if ((int) $filters['category'] > 0): ?><input type="hidden" name="category" value="<?= (int) $filters['category'] ?>"><?php endif; ?>
            <div class="menu-toolbar__selects form-ra">
                <label class="visually-hidden" for="menuPrice">Giá tối đa</label>
                <select id="menuPrice" name="max_price" data-autosubmit>
                    <option value="">Mọi mức giá</option>
                    <?php foreach ($priceOptions as $value => $label): ?>
                        <option value="<?= $value ?>" <?= (int) $filters['max_price'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="visually-hidden" for="menuSort">Sắp xếp</label>
                <select id="menuSort" name="sort" data-autosubmit>
                    <option value="featured" <?= selected('featured', $filters['sort']) ?>>Theo nhóm món</option>
                    <option value="price_asc" <?= selected('price_asc', $filters['sort']) ?>>Giá tăng dần</option>
                    <option value="price_desc" <?= selected('price_desc', $filters['sort']) ?>>Giá giảm dần</option>
                    <option value="name" <?= selected('name', $filters['sort']) ?>>Tên A–Z</option>
                </select>
                <button class="btn-ra" type="submit">Lọc</button>
            </div>
        </form>

        <nav class="chips-ra menu-chips" aria-label="Nhóm món">
            <a class="chip-ra <?= (int) $filters['category'] === 0 ? 'is-active' : '' ?>" href="<?= e($query(['category' => null, 'page' => null])) ?>" <?= (int) $filters['category'] === 0 ? 'aria-current="true"' : '' ?>>Tất cả</a>
            <?php foreach ($categories as $category): ?>
                <?php $isOn = (int) $filters['category'] === (int) $category['id']; ?>
                <a class="chip-ra <?= $isOn ? 'is-active' : '' ?>" href="<?= e($query(['category' => (int) $category['id'], 'page' => null])) ?>" <?= $isOn ? 'aria-current="true"' : '' ?>><?= e((string) $category['name']) ?></a>
            <?php endforeach; ?>
            <a class="chip-ra" href="<?= url('/combos') ?>">Combo bàn &amp; tiệc <i data-lucide="arrow-up-right" aria-hidden="true"></i></a>
        </nav>

        <div class="menu-result">
            <p class="menu-result__count" role="status">
                <?= $total ?> món<?= $filters['q'] !== '' ? ' cho “' . e($filters['q']) . '”' : '' ?><?= $pages > 1 ? ' · trang ' . $page . '/' . $pages : '' ?>
            </p>
            <?php if ($filters['q'] !== '' || (int) $filters['max_price'] > 0 || (int) $filters['category'] > 0): ?>
                <a class="link-arrow" href="<?= url('/menu') ?>">Xoá bộ lọc</a>
            <?php endif; ?>
        </div>

        <?php if ($items === []): ?>
            <div class="panel-ra empty-state">
                <i data-lucide="search-x" aria-hidden="true"></i>
                <h2>Chưa có món phù hợp</h2>
                <p>Thử bỏ bớt bộ lọc, hoặc hỏi AI để được gợi ý món theo khẩu vị và ngân sách.</p>
                <div class="actions-ra" style="justify-content:center">
                    <a class="btn-ra btn-ra--outline" href="<?= url('/menu') ?>">Xem tất cả món</a>
                    <a class="btn-ra" href="<?= url('/ai' . ($filters['q'] !== '' ? '?q=' . rawurlencode($filters['q']) : '')) ?>">Hỏi AI</a>
                </div>
            </div>
        <?php else: ?>
            <div class="dish-grid">
                <?php foreach ($items as $item): ?>
                    <?php $cardHeading = 'h2'; require __DIR__ . '/../partials/dish-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($pages > 1): ?>
            <nav class="pager-ra" aria-label="Phân trang thực đơn">
                <?php if ($page > 1): ?><a href="<?= e($query(['page' => $page - 1])) ?>" aria-label="Trang trước"><i data-lucide="chevron-left" aria-hidden="true"></i></a><?php endif; ?>
                <?php for ($p = 1; $p <= $pages; $p++): ?>
                    <?php if ($p === $page): ?>
                        <span aria-current="page"><?= $p ?></span>
                    <?php else: ?>
                        <a href="<?= e($query(['page' => $p > 1 ? $p : null])) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $pages): ?><a href="<?= e($query(['page' => $page + 1])) ?>" aria-label="Trang sau"><i data-lucide="chevron-right" aria-hidden="true"></i></a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
</section>

<section class="section-ra section-ra--forest menu-cta">
    <div class="container-ra menu-cta__inner">
        <div>
            <span class="kicker kicker--light"><span class="kicker-index">02</span>Chưa chọn được?</span>
            <h2 class="section-title">Để AI gợi ý theo số khách và ngân sách.</h2>
        </div>
        <div class="actions-ra">
            <a class="btn-ra btn-ra--on-image" href="<?= url('/ai') ?>"><i data-lucide="sparkles" aria-hidden="true"></i> Hỏi AI</a>
            <a class="btn-ra btn-ra--outline-light" href="<?= url('/bookings/create') ?>">Đặt bàn</a>
        </div>
    </div>
</section>
