<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Đặt bàn/tiệc</h1>
        <p class="text-muted small mb-0">Quản lý yêu cầu và trạng thái.</p>
    </div>
</div>

<div class="card app-card mb-3">
    <div class="card-body">
        <form method="get" action="<?= url('/admin/bookings') ?>" class="row g-2">
            <div class="col-md-3">
                <select class="form-select" name="status">
                    <option value="">Tất cả trạng thái</option>
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= e((string) $status) ?>" <?= selected($filters['status'] ?? '', $status) ?>><?= e((string) $status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><input class="form-control" type="date" name="date" value="<?= e((string) ($filters['date'] ?? '')) ?>"></div>
            <div class="col-md-2"><button class="btn btn-app w-100" type="submit">Lọc</button></div>
            <div class="col-md-2"><a class="btn btn-outline-secondary w-100" href="<?= url('/admin/bookings') ?>">Đặt lại</a></div>
        </form>
    </div>
</div>

<div class="card app-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Mã</th><th>Khách</th><th>Ngày/giờ</th><th>Khách</th><th>Bàn</th><th>Trạng thái</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($bookings as $booking): ?>
                    <tr>
                        <td><?= e((string) ($booking['code'] ?? '')) ?></td>
                        <td><?= e((string) ($booking['customer_name'] ?? '')) ?></td>
                        <td><?= e(format_date($booking['reservation_date'] ?? null)) ?> <?= e(substr((string) ($booking['start_time'] ?? ''), 0, 5)) ?></td>
                        <td><?= (int) ($booking['party_size'] ?? 0) ?></td>
                        <td><?= e(str_replace('|', ', ', (string) ($booking['table_nos'] ?? 'Tự động'))) ?></td>
                        <td><?= status_badge((string) ($booking['status'] ?? '')) ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= url('/admin/bookings/' . (int) ($booking['id'] ?? 0)) ?>">Chi tiết</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
