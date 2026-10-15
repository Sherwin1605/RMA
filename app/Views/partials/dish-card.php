<?php
/** Thẻ món dùng chung. Cần biến $item (id, name, description, price, image_path, prep_time, category_name). */
$cardHeading = $cardHeading ?? 'h3';
?>
<article class="dish-card">
    <div class="dish-card__media">
        <img src="<?= e(dish_image($item['image_path'] ?? null)) ?>" alt="" loading="lazy" width="800" height="600">
        <?php if (!empty($item['category_name'])): ?><span class="dish-card__tag"><?= e((string) $item['category_name']) ?></span><?php endif; ?>
    </div>
    <div class="dish-card__body">
        <<?= $cardHeading ?> class="dish-card__name"><a href="<?= url('/menu/' . (int) $item['id']) ?>"><?= e((string) $item['name']) ?></a></<?= $cardHeading ?>>
        <?php if (!empty($item['description'])): ?><p class="dish-card__desc"><?= e((string) $item['description']) ?></p><?php endif; ?>
        <div class="dish-card__meta">
            <span><?php if (!empty($item['prep_time'])): ?><i data-lucide="clock" aria-hidden="true"></i> <?= (int) $item['prep_time'] ?> phút<?php endif; ?></span>
            <span class="price-ra dish-card__price"><?= e(format_money($item['price'] ?? 0)) ?></span>
        </div>
    </div>
</article>
