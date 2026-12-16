<?php
$r = $reservation;
$remaining = max(0, $deposit - $paid);
$outcomeText = [
    'success' => ['success', 'Đã ghi nhận giao dịch. Trạng thái cọc sẽ cập nhật khi nhà hàng nhận được tiền.'],
    'fail' => ['error', 'Thanh toán chưa thành công. Bạn có thể thử lại hoặc thanh toán tại quầy.'],
    'cancel' => ['warn', 'Bạn đã hủy giao dịch. Đơn đặt vẫn được giữ, bạn có thể thanh toán lại bất cứ lúc nào.'],
];
?>
<section class="section-ra section-ra--tight list-page">
    <div class="container-ra">
        <div class="list-page__head">
            <div>
                <span class="kicker"><span class="kicker-index">02</span>Xác nhận đặt chỗ</span>
                <h1 class="section-title">Đặt cọc cho đơn <?= e((string) $r['code']) ?></h1>
                <p class="section-lead">Kiểm tra lại thông tin rồi thanh toán cọc để giữ bàn cho buổi tiệc.</p>
            </div>
            <a class="btn-ra btn-ra--ghost" href="<?= url('/bookings') ?>"><i data-lucide="arrow-left" aria-hidden="true"></i> Đặt bàn của tôi</a>
        </div>

        <?php if ($outcome !== ''): ?>
            <div class="alert-ra alert-ra--<?= e($outcomeText[$outcome][0]) ?>" role="status"><?= e($outcomeText[$outcome][1]) ?></div>
        <?php endif; ?>

        <div class="pay-layout">
            <article class="panel-ra">
                <header class="reservation-card-ra__head">
                    <div>
                        <span class="reservation-card-ra__code">Thông tin đặt chỗ</span>
                        <h2 class="reservation-card-ra__date"><?= e(format_date($r['reservation_date'] ?? null)) ?> · <?= e(substr((string) $r['start_time'], 0, 5)) ?>–<?= e(substr((string) $r['end_time'], 0, 5)) ?></h2>
                    </div>
                    <?= status_pill((string) $r['status']) ?>
                </header>
                <dl class="dl-ra">
                    <dt>Hình thức</dt><dd><?= e(status_text((string) $r['reservation_type'])) ?> · <?= (int) $r['party_size'] ?> khách</dd>
                    <dt>Khu vực</dt><dd><?= e((string) ($r['zone_name'] ?? 'Bất kỳ')) ?></dd>
                    <dt>Bàn</dt><dd><?= e((string) ($r['table_nos'] ?? 'Tự xếp')) ?></dd>
                    <?php if (!empty($r['special_requests'])): ?>
                        <dt>Ghi chú</dt><dd><?= e((string) $r['special_requests']) ?></dd>
                    <?php endif; ?>
                </dl>
            </article>

            <article class="panel-ra pay-box">
                <?php if ($deposit <= 0): ?>
                    <h2 class="booking-summary__title">Không cần đặt cọc</h2>
                    <p>Đơn bàn thường không cần cọc. Nhà hàng sẽ xác nhận và giữ bàn cho bạn.</p>
                <?php else: ?>
                    <h2 class="booking-summary__title">Hoá đơn đặt cọc</h2>
                    <dl class="dl-ra">
                        <dt>Mã hoá đơn</dt><dd><?= e((string) ($invoice['invoice_code'] ?? '—')) ?></dd>
                        <dt>Số tiền cọc</dt><dd><?= e(format_money($deposit)) ?></dd>
                        <dt>Đã thanh toán</dt><dd><?= e(format_money($paid)) ?></dd>
                        <dt>Trạng thái</dt><dd><?= $paid >= $deposit ? status_pill('paid') : status_pill('unpaid') ?></dd>
                    </dl>
                    <div class="booking-summary__deposit">
                        <span>Cần thanh toán</span>
                        <strong><?= e(format_money($remaining)) ?></strong>
                    </div>

                    <?php if ($canPay): ?>
                        <div class="pay-options">
                            <button class="btn-ra btn-ra--accent btn-ra--block" type="button" data-action="checkout" data-invoice="<?= (int) $invoice['id'] ?>">
                                <i data-lucide="qr-code" aria-hidden="true"></i> Thanh toán qua mã QR
                            </button>
                            <p class="hint" id="payStatus" aria-live="polite"></p>
                            <div class="pay-qr" id="payQr" hidden>
                                <img class="pay-qr__img" id="payQrImg" alt="Mã VietQR chuyển khoản đặt cọc" width="280" height="280">
                                <dl class="dl-ra pay-qr__info">
                                    <dt>Ngân hàng</dt><dd id="payQrBank"></dd>
                                    <dt>Số tài khoản</dt><dd id="payQrAcc"></dd>
                                    <dt>Chủ tài khoản</dt><dd id="payQrHolder"></dd>
                                    <dt>Số tiền</dt><dd id="payQrAmount"></dd>
                                    <dt>Nội dung</dt><dd><strong id="payQrContent"></strong></dd>
                                </dl>
                                <p class="hint">Mở ứng dụng ngân hàng, quét mã và giữ nguyên nội dung chuyển khoản. Trang sẽ tự cập nhật khi nhà hàng nhận được tiền.</p>
                            </div>
                            <div class="pay-counter">
                                <i data-lucide="store" aria-hidden="true"></i>
                                <span><strong>Thanh toán tại quầy:</strong> báo mã <?= e((string) $r['code']) ?> cho lễ tân khi đến, nhân viên ghi nhận cọc trên hệ thống.</span>
                            </div>
                        </div>
                    <?php elseif ($paid >= $deposit): ?>
                        <div class="alert-ra alert-ra--success">Đã nhận đủ tiền cọc. Hẹn gặp bạn tại R&amp;A.</div>
                    <?php else: ?>
                        <div class="alert-ra alert-ra--info">Đơn này đã đóng (<?= e(status_text((string) $r['status'])) ?>), không thể thanh toán cọc.</div>
                    <?php endif; ?>
                <?php endif; ?>
            </article>
        </div>
    </div>
</section>

<?php if ($canPay): ?>
<script>
(function () {
    var btn = document.querySelector('[data-action="checkout"]');
    var status = document.getElementById('payStatus');
    if (!btn) return;
    var token = document.querySelector('meta[name="csrf-token"]');
    var money = function (v) { return Number(v).toLocaleString('vi-VN') + ' ₫'; };
    var poll = null;
    function watch(invoiceId) {
        if (poll) return;
        poll = setInterval(function () {
            fetch('<?= url('/api/payments') ?>/' + invoiceId + '/status', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (res.success && res.data && res.data.paid) {
                        clearInterval(poll);
                        status.textContent = 'Đã nhận tiền cọc. Đang tải lại trang…';
                        setTimeout(function () { location.reload(); }, 1200);
                    }
                }).catch(function () {});
        }, 5000);
    }
    btn.addEventListener('click', function () {
        btn.disabled = true;
        status.textContent = 'Đang tạo mã QR…';
        fetch('<?= url('/api/payments/checkout') ?>', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token ? token.content : '' },
            body: JSON.stringify({ invoice_id: Number(btn.dataset.invoice) })
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (!res.success || !res.data || !res.data.qr_url) {
                status.textContent = 'Chưa tạo được mã QR: ' + (res.error || 'lỗi không xác định') + '. Vui lòng thanh toán tại quầy.';
                btn.disabled = false;
                return;
            }
            var d = res.data;
            document.getElementById('payQrImg').src = d.qr_url;
            document.getElementById('payQrBank').textContent = d.bank;
            document.getElementById('payQrAcc').textContent = d.account;
            document.getElementById('payQrHolder').textContent = d.holder;
            document.getElementById('payQrAmount').textContent = money(d.amount);
            document.getElementById('payQrContent').textContent = d.content;
            document.getElementById('payQr').hidden = false;
            btn.hidden = true;
            status.textContent = 'Quét mã QR bên dưới để chuyển khoản.';
            watch(d.invoice_id);
        }).catch(function () {
            status.textContent = 'Không kết nối được máy chủ. Vui lòng thử lại.';
            btn.disabled = false;
        });
    });
})();
</script>
<?php endif; ?>
