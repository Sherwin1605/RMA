<footer class="ra-footer">
    <div class="container-ra ra-footer__top">
        <div class="ra-footer__brand">
            <a class="ra-brand ra-brand--light" href="<?= url('/') ?>" aria-label="R&amp;A — trang chủ">
                <img class="ra-brand__mark" src="<?= asset('images/logo.svg') ?>" alt="" width="40" height="40">
                <span class="ra-brand__type">
                    <span class="ra-brand__name">R&amp;A</span>
                    <span class="ra-brand__tag">Nhà hàng Việt</span>
                </span>
            </a>
            <p>Một góc ấm cho bữa cơm gia đình, những món Việt quen thuộc và thời gian ngồi lại cùng nhau.</p>
            <a class="btn-ra btn-ra--on-image btn-ra--sm" href="<?= url('/bookings/create') ?>">Đặt bàn ngay</a>
        </div>
        <nav class="ra-footer__col" aria-label="Khám phá">
            <h2 class="ra-footer__heading">Khám phá</h2>
            <a href="<?= url('/menu') ?>">Thực đơn</a>
            <a href="<?= url('/combos') ?>">Combo bàn &amp; tiệc</a>
            <a href="<?= url('/ai') ?>">Tư vấn AI</a>
            <a href="<?= url('/bookings/create') ?>">Đặt bàn/tiệc</a>
        </nav>
        <nav class="ra-footer__col" aria-label="Khách hàng">
            <h2 class="ra-footer__heading">Khách hàng</h2>
            <a href="<?= url('/bookings') ?>">Đặt bàn của tôi</a>
            <a href="<?= url('/ai/history') ?>">Lịch sử tư vấn AI</a>
            <a href="<?= url('/profile') ?>">Hồ sơ</a>
            <?php if (\App\Core\Auth::user() === null): ?>
                <a href="<?= url('/login') ?>">Đăng nhập</a>
            <?php endif; ?>
        </nav>
        <div class="ra-footer__col">
            <h2 class="ra-footer__heading">Ghé R&amp;A</h2>
            <p><i data-lucide="map-pin" aria-hidden="true"></i> Số 1 Đường Minh Hoạ, TP. Thái Nguyên</p>
            <p><i data-lucide="clock" aria-hidden="true"></i> 10:00 – 22:00 mỗi ngày</p>
            <p><i data-lucide="phone" aria-hidden="true"></i> <a href="tel:+84000000000">000 000 0000</a></p>
            <p><i data-lucide="mail" aria-hidden="true"></i> <a href="mailto:hello@ra.example">hello@ra.example</a></p>
        </div>
    </div>
    <div class="container-ra ra-footer__bottom">
        <span>&copy; <?= date('Y') ?> R&amp;A — Đồ án tốt nghiệp H01. Địa chỉ, số điện thoại và dữ liệu là thông tin minh hoạ.</span>
        <span>Ảnh: Wikimedia Commons, Unsplash (<a href="<?= asset('images/CREDITS.md') ?>">nguồn ảnh</a>) · Font: Google Fonts · Icon: Lucide</span>
    </div>
</footer>
