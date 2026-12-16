<?php
$name = (string) ($item['name'] ?? '');
?>
<section class="section-ra dish-detail">
    <div class="container-ra">
        <nav class="dish-detail__crumbs" aria-label="Đường dẫn">
            <a href="<?= url('/menu') ?>">Thực đơn</a>
            <i data-lucide="chevron-right" aria-hidden="true"></i>
            <?php if (!empty($item['category_id'])): ?>
                <a href="<?= url('/menu?category=' . (int) $item['category_id']) ?>"><?= e((string) ($item['category_name'] ?? 'Món')) ?></a>
                <i data-lucide="chevron-right" aria-hidden="true"></i>
            <?php endif; ?>
            <span aria-current="page"><?= e($name) ?></span>
        </nav>

        <div class="dish-detail__grid">
            <div class="dish-detail__media">
                <img src="<?= e(dish_image($item['image_path'] ?? null)) ?>" alt="Món <?= e($name) ?>" width="800" height="600">
            </div>
            <div class="dish-detail__body">
                <span class="kicker"><span class="kicker-index"><?= sprintf('%03d', (int) $item['id']) ?></span><?= e((string) ($item['category_name'] ?? 'Món')) ?></span>
                <h1 class="section-title"><?= e($name) ?></h1>
                <p class="section-lead"><?= e((string) ($item['description'] ?? '')) ?></p>
                <div class="dish-detail__facts">
                    <div><span>Giá</span><strong class="price-ra"><?= e(format_money($item['price'] ?? 0)) ?></strong></div>
                    <?php if (!empty($item['prep_time'])): ?>
                        <div><span>Chế biến</span><strong><?= (int) $item['prep_time'] ?> phút</strong></div>
                    <?php endif; ?>
                    <div><span>Nhóm món</span><strong><?= e((string) ($item['category_name'] ?? '—')) ?></strong></div>
                </div>
                <div class="actions-ra">
                    <a class="btn-ra" href="<?= url('/bookings/create') ?>"><i data-lucide="calendar-plus" aria-hidden="true"></i> Đặt bàn ăn món này</a>
                    <a class="btn-ra btn-ra--outline" href="<?= url('/ai?q=' . rawurlencode('Gợi ý món ăn kèm với ' . $name)) ?>"><i data-lucide="sparkles" aria-hidden="true"></i> Hỏi AI về món này</a>
                </div>

                <div class="panel-ra panel-ra--flat dish-detail__ingredients">
                    <h2 class="panel-ra__title">Nguyên liệu chính <span class="text-muted-ra" style="font-size:.8em;font-weight:400">(định lượng cho 1 phần)</span></h2>
                    <?php if ($ingredients === []): ?>
                        <p class="text-muted-ra" style="margin:0">Món này chưa được mô tả nguyên liệu.</p>
                    <?php else: ?>
                        <ul class="ingredient-list-ra">
                            <?php foreach ($ingredients as $ingredient): ?>
                                <li><span><?= e((string) ($ingredient['name'] ?? '')) ?></span><span><?= e(format_portion($ingredient['quantity'] ?? 0, (string) ($ingredient['unit'] ?? ''))) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-ra section-ra--cream related-dishes">
    <div class="container-ra">
        <div class="home-head">
            <div>
                <span class="kicker"><span class="kicker-index">+</span>Cùng nhóm món</span>
                <h2 class="section-title">Có thể bạn cũng thích</h2>
            </div>
            <a class="btn-ra btn-ra--outline" href="<?= url('/menu' . (!empty($item['category_id']) ? '?category=' . (int) $item['category_id'] : '')) ?>">Xem cả nhóm <i data-lucide="arrow-right" aria-hidden="true"></i></a>
        </div>
        <?php if ($related === []): ?>
            <p class="text-muted-ra">Chưa có món tương tự.</p>
        <?php else: ?>
            <div class="dish-grid home-menu__grid">
                <?php foreach ($related as $item): ?>
                    <?php require __DIR__ . '/../partials/dish-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
