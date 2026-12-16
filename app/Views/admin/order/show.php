<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Chi tiết đơn <?= e((string) ($order['code'] ?? '')) ?></h1>
        <p class="text-muted small mb-0"><?= e(format_date($order['created_at'] ?? null, 'd/m/Y H:i')) ?> · <?= e((string) ($order['order_type'] ?? '')) ?></p>
    </div>
    <div class="d-flex gap-2">
        <span class="align-self-center"><?= status_badge((string) ($order['status'] ?? '')) ?></span>
        <a class="btn btn-outline-secondary" href="<?= url('/admin/orders') ?>">← Danh sách</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card app-card mb-3">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Thông tin đơn</h2>
                <p class="mb-1"><strong>Khách:</strong> <?= e((string) ($order['customer_name'] ?? '')) ?> · <?= e((string) ($order['customer_phone'] ?? '')) ?></p>
                <p class="mb-1"><strong>Nhân viên:</strong> <?= e((string) ($order['staff_name'] ?? '')) ?> · <strong>Bàn:</strong> <?= e((string) ($order['table_no'] ?? '—')) ?></p>
                <p class="mb-1"><strong>Tạm tính:</strong> <?= e(format_money($order['subtotal'] ?? 0)) ?> · <strong>Giảm:</strong> <?= e(format_money($order['discount'] ?? 0)) ?> · <strong>Thuế:</strong> <?= e(format_money($order['tax'] ?? 0)) ?></p>
                <p class="mb-0 fs-5"><strong>Tổng:</strong> <?= e(format_money($order['total'] ?? 0)) ?></p>
                <?php if (!empty($order['notes'])): ?><p class="small text-muted mt-2 mb-0">Ghi chú: <?= e((string) $order['notes']) ?></p><?php endif; ?>
            </div>
        </div>
        <div class="card app-card">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Món trong đơn</h2>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Món</th><th>SL</th><th>Đơn giá</th><th>Thành tiền</th><th>Ghi chú</th></tr></thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= e((string) ($item['menu_name'] ?? '')) ?></td>
                                <td><?= (int) ($item['quantity'] ?? 0) ?></td>
                                <td><?= e(format_money($item['unit_price'] ?? 0)) ?></td>
                                <td><?= e(format_money($item['total'] ?? 0)) ?></td>
                                <td class="small text-muted"><?= e((string) ($item['notes'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card app-card mb-3">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Cập nhật trạng thái</h2>
                <form method="post" action="<?= url('/admin/orders/' . (int) ($order['id'] ?? 0) . '/status') ?>" class="vstack gap-2">
                    <?= csrf_field() ?>
                    <select class="form-select" name="status">
                        <?php foreach (['pending', 'confirmed', 'preparing', 'served', 'completed', 'cancelled'] as $status): ?>
                            <option value="<?= e($status) ?>" <?= selected($order['status'] ?? '', $status) ?>><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-app" type="submit">Lưu</button>
                </form>
            </div>
        </div>
        <div class="card app-card">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Hoá đơn & thanh toán</h2>
                <?php if ($invoice === null && $payments === []): ?>
                    <p class="text-muted mb-0">Chưa có hoá đơn/thanh toán.</p>
                <?php else: ?>
                    <?php if ($invoice !== null): ?>
                        <div class="border rounded p-2 mb-2">
                            <div class="d-flex justify-content-between"><span><?= e((string) ($invoice['invoice_code'] ?? '')) ?></span><?= status_badge((string) ($invoice['status'] ?? '')) ?></div>
                            <div class="small text-muted">Tổng: <?= e(format_money($invoice['total'] ?? 0)) ?> · <?= e((string) ($invoice['payment_method'] ?? '')) ?></div>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($payments as $payment): ?>
                        <div class="d-flex justify-content-between small"><span><?= e((string) ($payment['provider'] ?? '')) ?> · <?= e((string) ($payment['status'] ?? '')) ?></span><span><?= e(format_money($payment['amount'] ?? 0)) ?></span></div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
