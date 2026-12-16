<?php
$segmentLabels = ['medium' => 'Tầm trung', 'premium' => 'Cao cấp', 'vip' => 'VIP'];
$segmentFilter = $segmentFilter ?? '';
?>
<section class="page-hero">
    <div class="page-hero__media"><img src="<?= asset('images/pages/combo-hero.webp') ?>" onerror="this.onerror=null;this.src='<?= asset('images/combo-hero.jpg') ?>'" alt="" width="1800" height="900"></div>
    <div class="container-ra">
        <span class="kicker kicker--light"><span class="kicker-index">01</span>Combo bàn &amp; tiệc</span>
        <h1 class="page-title page-hero__title"><?= count($combos) ?> combo cho mọi dịp</h1>
        <p class="page-hero__lead">Món đã chọn sẵn từ thực đơn, ghi rõ thành phần và số khách phù hợp. Giá là giá trọn combo, không phải giá mỗi người.</p>
    </div>
</section>

<section class="section-ra section-ra--tight">
    <div class="container-ra">
        <nav class="chips-ra menu-chips" aria-label="Lọc theo phân khúc">
            <a class="chip-ra <?= $segmentFilter === '' ? 'is-active' : '' ?>" href="<?= url('/combos') ?>">Tất cả</a>
            <?php foreach ($segmentLabels as $key => $label): ?>
                <a class="chip-ra <?= $segmentFilter === $key ? 'is-active' : '' ?>" href="<?= url('/combos?segment=' . $key) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($combos === []): ?>
            <div class="panel-ra empty-state"><i data-lucide="utensils" aria-hidden="true"></i><h2>Chưa có combo để hiển thị</h2></div>
        <?php else: ?>
            <div class="combo-grid">
                <?php foreach ($combos as $combo): ?>
                    <?php $parts = $itemsByCombo[(int) $combo['id']] ?? []; $segment = (string) ($combo['segment'] ?? 'medium'); ?>
                    <article class="combo-card" id="combo-<?= (int) $combo['id'] ?>">
                        <div class="combo-card__media">
                            <img src="<?= e(dish_image($combo['image_path'] ?? null)) ?>" alt="" loading="lazy" width="1200" height="750">
                            <span class="combo-card__segment combo-card__segment--<?= e($segment) ?>"><?= e($segmentLabels[$segment] ?? $segment) ?></span>
                        </div>
                        <div class="combo-card__body">
                            <span class="combo-card__code"><?= e((string) $combo['code']) ?></span>
                            <h2 class="combo-card__name"><?= e((string) $combo['name']) ?></h2>
                            <p class="text-muted-ra" style="margin:0"><?= e((string) ($combo['description'] ?? '')) ?></p>
                            <div class="combo-card__facts">
                                <span><i data-lucide="users" aria-hidden="true"></i> <?= (int) $combo['min_people'] ?>–<?= (int) $combo['max_people'] ?> người</span>
                                <?php if (!empty($combo['style'])): ?><span><i data-lucide="chef-hat" aria-hidden="true"></i> <?= e((string) $combo['style']) ?></span><?php endif; ?>
                                <?php if (!empty($combo['occasion'])): ?><span><i data-lucide="party-popper" aria-hidden="true"></i> <?= e((string) $combo['occasion']) ?></span><?php endif; ?>
                            </div>
                            <?php if ($parts === []): ?>
                                <p class="combo-card__items text-muted-ra">Thành phần sẽ được nhà hàng tư vấn khi đặt tiệc.</p>
                            <?php else: ?>
                                <ul class="combo-card__items">
                                    <?php foreach ($parts as $part): ?>
                                        <li><b><?= (int) $part['quantity'] ?>×</b><?php if (!empty($part['menu_item_id']) && (int) ($part['menu_is_active'] ?? 0) === 1): ?><a href="<?= url('/menu/' . (int) $part['menu_item_id']) ?>"><?= e((string) $part['resolved_name']) ?></a><?php else: ?><?= e((string) $part['resolved_name']) ?><?php endif; ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <div class="combo-card__footer">
                                <span class="combo-card__price price-ra"><?= e(format_money($combo['price'])) ?></span>
                                <div class="actions-ra">
                                    <a class="btn-ra btn-ra--sm btn-ra--outline" href="<?= url('/ai?q=' . rawurlencode('Tư vấn combo ' . $combo['name'] . ' cho ' . (int) $combo['max_people'] . ' người')) ?>">Hỏi AI</a>
                                    <a class="btn-ra btn-ra--sm" href="<?= url('/bookings/create?type=party&party_size=' . (int) $combo['max_people'] . '&note=' . rawurlencode('Đặt kèm combo ' . $combo['code'] . ' – ' . $combo['name'])) ?>">Đặt bàn kèm combo</a>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
