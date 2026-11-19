<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Đơn hàng</h1>
        <p class="text-muted small mb-0">Quản lý đơn tại bàn, mang về và tiệc.</p>
    </div>
</div>

<div class="card app-card mb-3">
    <div class="card-body">
        <form method="get" action="<?= url('/admin/orders') ?>" class="row g-2">
            <div class="col-md-3">
                <select class="form-select" name="status">
                    <option value="">Tất cả trạng thái</option>
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= e((string) $status) ?>" <?= selected($filters['status'] ?? '', $status) ?>><?= e((string) $status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select class="form-select" name="type">
                    <option value="">Tất cả loại</option>
                    <?php foreach ($types as $type): ?>
                        <option value="<?= e((string) $type) ?>" <?= selected($filters['type'] ?? '', $type) ?>><?= e((string) $type) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-app w-100" type="submit">Lọc</button></div>
            <div class="col-md-2"><a class="btn btn-outline-secondary w-100" href="<?= url('/admin/orders') ?>">Đặt lại</a></div>
        </form>
    </div>
</div>

<div class="card app-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Mã</th><th>Khách</th><th>Loại</th><th>Số món</th><th>Trạng thái</th><th>Hoá đơn</th><th>Tổng</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td><?= e((string) ($order['code'] ?? '')) ?></td>
                        <td><?= e((string) ($order['customer_name'] ?? '')) ?></td>
                        <td><?= e((string) ($order['order_type'] ?? '')) ?></td>
                        <td><?= (int) ($order['item_count'] ?? 0) ?></td>
                        <td><?= status_badge((string) ($order['status'] ?? '')) ?></td>
                        <td><?= e((string) ($order['invoice_code'] ?? '—')) ?><br><span class="small text-muted"><?= e((string) ($order['invoice_status'] ?? '')) ?></span></td>
                        <td><?= e(format_money($order['total'] ?? 0)) ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= url('/admin/orders/' . (int) ($order['id'] ?? 0)) ?>">Chi tiết</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
