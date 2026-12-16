<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Chi tiết đặt bàn/tiệc</h1>
        <p class="text-muted small mb-0"><?= e((string) ($booking['code'] ?? '')) ?> · <?= e(format_date($booking['reservation_date'] ?? null)) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= url('/admin/bookings') ?>">← Danh sách</a>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card app-card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <h2 class="h5 mb-0"><?= e((string) ($booking['title'] ?? 'Đặt bàn/tiệc')) ?></h2>
                    <?= status_badge((string) ($booking['status'] ?? '')) ?>
                </div>
                <p class="mb-1"><strong>Khách:</strong> <?= e((string) ($booking['customer_name'] ?? '')) ?> · <?= e((string) ($booking['customer_phone'] ?? '')) ?></p>
                <p class="mb-1"><strong>Thời gian:</strong> <?= e(format_date($booking['reservation_date'] ?? null)) ?> <?= e(substr((string) ($booking['start_time'] ?? ''), 0, 5)) ?> – <?= e(substr((string) ($booking['end_time'] ?? ''), 0, 5)) ?></p>
                <p class="mb-1"><strong>Số khách:</strong> <?= (int) ($booking['party_size'] ?? 0) ?> · <strong>Loại:</strong> <?= e((string) ($booking['reservation_type'] ?? '')) ?></p>
                <p class="mb-1"><strong>Khu vực:</strong> <?= e((string) ($booking['zone_name'] ?? 'Tuỳ chọn')) ?> · <strong>Nhân viên:</strong> <?= e((string) ($booking['staff_name'] ?? 'Chưa phân công')) ?></p>
                <p class="mb-1"><strong>Cọc:</strong> <?= e(format_money($booking['deposit_amount'] ?? 0)) ?> · <strong>Đã trả:</strong> <?= e(format_money($booking['deposit_paid'] ?? 0)) ?></p>
                <?php if (!empty($booking['special_requests'])): ?><p class="mb-0 small text-muted">Yêu cầu: <?= e((string) $booking['special_requests']) ?></p><?php endif; ?>
            </div>
        </div>
        <div class="card app-card">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Bàn được phân công</h2>
                <?php if ($tables === []): ?><p class="text-muted mb-0">Chưa phân công bàn.</p><?php else: ?>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($tables as $table): ?><span class="badge text-bg-light border">Bàn <?= e((string) ($table['table_no'] ?? '')) ?> (<?= (int) ($table['capacity'] ?? 0) ?>)</span><?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card app-card mb-3">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Cập nhật trạng thái</h2>
                <form method="post" action="<?= url('/admin/bookings/' . (int) ($booking['id'] ?? 0) . '/status') ?>" class="vstack gap-2">
                    <?= csrf_field() ?>
                    <select class="form-select" name="status">
                        <?php foreach (['pending', 'confirmed', 'seated', 'served', 'completed', 'cancelled', 'no_show'] as $status): ?>
                            <option value="<?= e($status) ?>" <?= selected($booking['status'] ?? '', $status) ?>><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input class="form-control" name="cancel_reason" placeholder="Lý do hủy (nếu hủy)" value="<?= e((string) ($booking['cancel_reason'] ?? '')) ?>">
                    <button class="btn btn-app" type="submit">Lưu</button>
                </form>
            </div>
        </div>
        <div class="card app-card">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Hoá đơn & thanh toán</h2>
                <?php if ($invoices === [] && $payments === []): ?>
                    <p class="text-muted mb-0">Chưa có hoá đơn/thanh toán.</p>
                <?php else: ?>
                    <?php foreach ($invoices as $invoice): ?>
                        <div class="border rounded p-2 mb-2">
                            <div class="d-flex justify-content-between"><span><?= e((string) ($invoice['invoice_code'] ?? '')) ?></span><?= status_badge((string) ($invoice['status'] ?? '')) ?></div>
                            <div class="small text-muted">Tổng: <?= e(format_money($invoice['total'] ?? 0)) ?> · Phương thức: <?= e((string) ($invoice['payment_method'] ?? '')) ?></div>
                        </div>
                    <?php endforeach; ?>
                    <?php foreach ($payments as $payment): ?>
                        <div class="d-flex justify-content-between small"><span><?= e((string) ($payment['provider'] ?? '')) ?> · <?= e((string) ($payment['status'] ?? '')) ?></span><span><?= e(format_money($payment['amount'] ?? 0)) ?></span></div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
