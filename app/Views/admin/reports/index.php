<?php
$pageTitle = 'Báo cáo';
$appCharts = [
    'revenueByMonth' => $revenueByMonth ?? [],
    'bookingsByStatus' => $bookingsByStatus ?? [],
];
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Báo cáo</h1>
        <p class="text-muted small mb-0">Số liệu tổng hợp và xuất CSV.</p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= url('/admin/reports/export?type=bookings') ?>">Xuất đặt bàn</a>
        <a class="btn btn-outline-secondary" href="<?= url('/admin/reports/export?type=orders') ?>">Xuất đơn</a>
        <a class="btn btn-outline-secondary" href="<?= url('/admin/reports/export?type=inventory') ?>">Xuất tồn kho</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-6 col-xl-3"><div class="card app-card"><div class="card-body">
        <div class="text-muted small">Doanh thu tháng</div><div class="h4"><?= e(format_money($summary['revenue_month'] ?? 0)) ?></div>
    </div></div></div>
    <div class="col-12 col-md-6 col-xl-3"><div class="card app-card"><div class="card-body">
        <div class="text-muted small">Đơn / đặt bàn</div><div class="h4"><?= (int) ($summary['orders_today'] ?? 0) ?> / <?= (int) ($summary['reservations_today'] ?? 0) ?></div>
    </div></div></div>
    <div class="col-12 col-md-6 col-xl-3"><div class="card app-card"><div class="card-body">
        <div class="text-muted small">Đặt chờ / tồn kho thấp</div><div class="h4"><?= (int) ($summary['pending_bookings'] ?? 0) ?> / <?= (int) ($summary['low_stock'] ?? 0) ?></div>
    </div></div></div>
    <div class="col-12 col-md-6 col-xl-3"><div class="card app-card"><div class="card-body">
        <div class="text-muted small">Món / tin AI</div><div class="h4"><?= (int) ($summary['menu_items'] ?? 0) ?> / <?= (int) ($summary['ai_messages'] ?? 0) ?></div>
    </div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-8"><div class="card app-card"><div class="card-body">
        <h2 class="h6 text-uppercase text-muted mb-3">Doanh thu 6 tháng</h2>
        <div style="height: 300px;"><canvas id="revenueChart"></canvas></div>
    </div></div></div>
    <div class="col-lg-4"><div class="card app-card"><div class="card-body">
        <h2 class="h6 text-uppercase text-muted mb-3">Trạng thái đặt bàn</h2>
        <div style="height: 300px;"><canvas id="bookingStatusChart"></canvas></div>
    </div></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-6"><div class="card app-card"><div class="card-body">
        <h2 class="h6 text-uppercase text-muted mb-3">Món bán chạy</h2>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>Món</th><th>SL</th><th>Doanh thu</th></tr></thead>
            <tbody><?php foreach ($topMenu ?? [] as $row): ?>
                <tr><td><?= e((string) ($row['name'] ?? '')) ?></td><td><?= (int) ($row['qty'] ?? 0) ?></td><td><?= e(format_money($row['revenue'] ?? 0)) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </div></div></div>
    <div class="col-lg-6"><div class="card app-card"><div class="card-body">
        <h2 class="h6 text-uppercase text-muted mb-3">Trạng thái đặt bàn</h2>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>Trạng thái</th><th>Số lượng</th></tr></thead>
            <tbody><?php foreach ($bookingsByStatus ?? [] as $row): ?>
                <tr><td><?= status_pill((string) ($row['status'] ?? '')) ?></td><td><?= (int) ($row['total'] ?? 0) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </div></div></div>
</div>

<script>
window.appCharts = <?= json_encode($appCharts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
