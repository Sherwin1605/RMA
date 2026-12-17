<?php
$stats = $stats ?? ['items' => 0, 'combos' => 0, 'categories' => 0];
$featured = $featured ?? [];
$combos = $combos ?? [];
$segmentLabel = ['medium' => 'Tầm trung', 'premium' => 'Cao cấp', 'vip' => 'VIP'];
$sections = [
    ['home', 'Chào mừng'],
    ['story', 'Câu chuyện'],
    ['menu', 'Thực đơn'],
    ['combos', 'Combo'],
    ['ai', 'Tư vấn AI'],
];
?>
<nav class="home-pager" aria-label="Các phần của trang chủ">
    <?php foreach ($sections as $i => [$id, $label]): ?>
        <a href="#<?= e($id) ?>" data-pager="<?= e($id) ?>" <?= $i === 0 ? 'aria-current="true"' : '' ?>>
            <span class="home-pager__num"><?= sprintf('%02d', $i + 1) ?></span>
            <span class="home-pager__label"><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<section class="home-section home-hero" id="home" data-section>
    <div class="home-hero__media">
        <img src="<?= asset('images/pages/hero.webp') ?>" onerror="this.onerror=null;this.src='<?= asset('images/hero.jpg') ?>'" alt="Không gian ấm cúng của nhà hàng R&amp;A" width="1800" height="1100" fetchpriority="high">
    </div>
    <div class="container-ra home-hero__inner">
        <span class="kicker kicker--light"><span class="kicker-index">01</span>R&amp;A · Nhà hàng Việt truyền thống</span>
        <h1 class="home-hero__title">Bữa cơm Việt,<br><em>trọn vị sum vầy.</em></h1>
        <p class="home-hero__lead">
            <?= (int) $stats['items'] ?> món và <?= (int) $stats['combos'] ?> combo từ phở, bún đến lẩu, nướng; đặt bàn hoặc đặt tiệc trực tuyến,
            và hỏi AI để chọn thực đơn vừa số khách, vừa ngân sách.
        </p>
        <form class="hero-ai-bar" data-hero-ai-form>
            <span class="hero-ai-bar__icon" aria-hidden="true"><i data-lucide="sparkles"></i></span>
            <label class="visually-hidden" for="heroAiInput">Hỏi Trợ lý AI hoặc đặt bàn ngay</label>
            <input id="heroAiInput" type="text" placeholder="Hỏi AI: Đặt tiệc 8 người tối thứ 7, tư vấn món không cay hay xuất mã VietQR…" autocomplete="off">
            <button class="btn-ra btn-ra--saffron" type="submit">Hỏi AI ngay <i data-lucide="arrow-right" aria-hidden="true"></i></button>
        </form>
        <div class="actions-ra">
            <a class="btn-ra btn-ra--on-image" href="<?= url('/menu') ?>">Xem thực đơn <i data-lucide="arrow-right" aria-hidden="true"></i></a>
            <a class="btn-ra btn-ra--outline-light" href="<?= url('/bookings/create') ?>">Đặt bàn/tiệc</a>
            <a class="btn-ra btn-ra--outline-light" href="<?= url('/ai') ?>"><i data-lucide="sparkles" aria-hidden="true"></i> Mở Trợ lý AI</a>
        </div>
    </div>
    <a class="home-hero__cue" href="#story">
        <span>Cuộn để khám phá</span>
        <i data-lucide="chevron-down" aria-hidden="true"></i>
    </a>
</section>

<section class="home-section home-split" id="story" data-section>
    <div class="container-ra home-split__grid">
        <div class="home-split__media home-split__media--stack">
            <img class="home-split__img-main" src="<?= asset('images/pages/story.webp') ?>" onerror="this.onerror=null;this.src='<?= asset('images/story.jpg') ?>'" alt="Bàn ăn gia đình với nhiều món Việt" width="1200" height="900" loading="lazy">
            <img class="home-split__img-float" src="<?= asset('images/pages/booking.webp') ?>" onerror="this.onerror=null;this.src='<?= asset('images/booking.jpg') ?>'" alt="" width="600" height="600" loading="lazy">
        </div>
        <div class="home-split__copy">
            <span class="kicker"><span class="kicker-index">02</span>Câu chuyện R&amp;A</span>
            <h2 class="section-title">Giữ vị quen,<br>làm kỹ từng món.</h2>
            <p class="section-lead">
                R&amp;A giữ lại hương vị quen thuộc của bữa cơm Việt: nồi nước dùng ninh lâu, bún phở đậm đà,
                món chính đơn giản nhưng làm kỹ. Không gian đủ rộng cho gia đình, đủ gần để trò chuyện.
            </p>
            <ul class="home-facts">
                <li><strong><?= (int) $stats['items'] ?></strong><span>món trong thực đơn</span></li>
                <li><strong><?= (int) $stats['categories'] ?></strong><span>nhóm món</span></li>
                <li><strong><?= (int) $stats['combos'] ?></strong><span>combo bàn &amp; tiệc</span></li>
            </ul>
            <a class="link-arrow" href="<?= url('/menu') ?>">Khám phá thực đơn <i data-lucide="arrow-right" aria-hidden="true"></i></a>
        </div>
    </div>
</section>

<section class="home-section home-menu" id="menu" data-section>
    <div class="container-ra">
        <div class="home-head">
            <div>
                <span class="kicker"><span class="kicker-index">03</span>Thực đơn</span>
                <h2 class="section-title"><?= (int) $stats['items'] ?> món, chọn theo khẩu vị.</h2>
            </div>
            <a class="btn-ra btn-ra--outline" href="<?= url('/menu') ?>">Xem tất cả món <i data-lucide="arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="dish-grid home-menu__grid">
            <?php foreach ($featured as $item): ?>
                <?php require __DIR__ . '/../partials/dish-card.php'; ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="home-section home-combos" id="combos" data-section>
    <div class="container-ra">
        <div class="home-head">
            <div>
                <span class="kicker kicker--light"><span class="kicker-index">04</span>Combo bàn &amp; tiệc</span>
                <h2 class="section-title"><?= (int) $stats['combos'] ?> combo cho mọi dịp.</h2>
                <p class="section-lead">Từ bữa cơm 3–4 người đến bàn tiệc 12 khách: món đã chọn sẵn, giá rõ, đặt bàn kèm combo trong một bước.</p>
            </div>
            <a class="btn-ra btn-ra--on-image" href="<?= url('/combos') ?>">Xem <?= (int) $stats['combos'] ?> combo <i data-lucide="arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="home-combos__grid">
            <?php foreach ($combos as $combo): ?>
                <a class="home-combo" href="<?= url('/combos#combo-' . (int) $combo['id']) ?>">
                    <img src="<?= e(dish_image($combo['image_path'] ?? null)) ?>" alt="" loading="lazy">
                    <span class="home-combo__shade" aria-hidden="true"></span>
                    <span class="home-combo__body">
                        <span class="home-combo__segment"><?= e($segmentLabel[$combo['segment']] ?? $combo['segment']) ?> · <?= (int) $combo['min_people'] ?>–<?= (int) $combo['max_people'] ?> người</span>
                        <span class="home-combo__name"><?= e((string) $combo['name']) ?></span>
                        <span class="home-combo__price"><?= e(format_money($combo['price'])) ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="home-section home-ai" id="ai" data-section>
    <div class="container-ra home-split__grid">
        <div class="home-split__copy">
            <span class="kicker"><span class="kicker-index">05</span>Trợ lý đặt bàn &amp; tư vấn ẩm thực</span>
            <h2 class="section-title">Chọn món, giữ bàn &amp; VietQR<br>ngay trong một khung chat.</h2>
            <p class="section-lead">
                Gợi ý thực đơn theo số khách, ngân sách và lưu ý dị ứng; kiểm tra bàn trống theo thời gian thực,
                báo giá cọc minh bạch và hỗ trợ giữ bàn nhanh qua mã VietQR.
            </p>
            <div class="actions-ra">
                <button class="btn-ra" type="button" data-ai-open-drawer><i data-lucide="sparkles" aria-hidden="true"></i> Trò chuyện ngay</button>
                <a class="btn-ra btn-ra--accent" href="<?= url('/ai') ?>"><i data-lucide="maximize-2" aria-hidden="true"></i> Mở toàn màn hình</a>
            </div>
        </div>
        <div class="home-chat" aria-hidden="true">
            <div class="home-chat__bubble home-chat__bubble--me">Nhóm 4 người, khoảng 800 nghìn, có 1 bạn không ăn hải sản.</div>
            <div class="home-chat__bubble">
                <strong>Gợi ý cho 4 khách · ~760.000 ₫</strong>
                <ul>
                    <li>Gà nướng muối ớt</li>
                    <li>Bò lá lốt</li>
                    <li>Lẩu bò nấm</li>
                    <li>Rau muống xào tỏi · 4 trà đá</li>
                </ul>
                <span>Không có hải sản. Muốn đặt bàn tối nay không?</span>
            </div>
            <div class="home-chat__chips"><span>Tiệc sinh nhật 10 người</span><span>Món chay</span><span>Dưới 300k</span></div>
        </div>
    </div>
</section>
