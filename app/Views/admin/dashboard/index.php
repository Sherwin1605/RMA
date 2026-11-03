<?php
$pageTitle = 'Bảng điều khiển';
$appCharts = [
    'revenueByMonth' => $summary['revenue_by_month'] ?? [],
    'bookingsByStatus' => $summary['bookings_by_status'] ?? [],
];
?>
<div class="admin-head">
    <div>
        <h1>Tổng quan hôm nay</h1>
        <p>Số liệu lấy trực tiếp từ đơn hàng, đặt bàn, tồn kho và hội thoại AI.</p>
    </div>
</div>
<div class="stat-grid">
    <div class="stat-card"><span class="stat-card__label">Doanh thu hôm nay</span><span class="stat-card__value"><?= e(format_money($summary['revenue_today'] ?? 0)) ?></span></div>
    <div class="stat-card"><span class="stat-card__label">Doanh thu tháng này</span><span class="stat-card__value"><?= e(format_money($summary['revenue_month'] ?? 0)) ?></span></div>
    <div class="stat-card"><span class="stat-card__label">Đơn / đặt bàn hôm nay</span><span class="stat-card__value"><?= (int) ($summary['orders_today'] ?? 0) ?> / <?= (int) ($summary['reservations_today'] ?? 0) ?></span></div>
    <div class="stat-card"><span class="stat-card__label">Đặt bàn chờ xác nhận</span><span class="stat-card__value"><?= (int) ($summary['pending_bookings'] ?? 0) ?></span></div>
    <div class="stat-card"><span class="stat-card__label">Nguyên liệu sắp hết</span><span class="stat-card__value"><?= (int) ($summary['low_stock'] ?? 0) ?></span></div>
    <div class="stat-card"><span class="stat-card__label">Tin nhắn tư vấn AI</span><span class="stat-card__value"><?= (int) ($summary['ai_messages'] ?? 0) ?></span></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card app-card">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Doanh thu 6 tháng gần nhất</h2>
                <div style="height: 300px;"><canvas id="revenueChart"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card app-card">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Trạng thái đặt bàn</h2>
                <div style="height: 300px;"><canvas id="bookingStatusChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card app-card">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Món bán chạy</h2>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Món</th><th class="text-end">SL</th><th class="text-end">Doanh thu</th></tr></thead>
                        <tbody>
                        <?php foreach ($summary['top_menu'] ?? [] as $row): ?>
                            <tr><td><?= e((string) ($row['name'] ?? '')) ?></td><td class="text-end"><?= (int) ($row['qty'] ?? 0) ?></td><td class="text-end"><?= e(format_money($row['revenue'] ?? 0)) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card app-card">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-muted mb-3">Cảnh báo tồn kho</h2>
                <?php if ($inventoryAlerts === []): ?>
                    <p class="text-muted mb-0">Không có cảnh báo.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th>Nguyên liệu</th><th>Tồn</th><th>Min</th><th>Hết hạn</th></tr></thead>
                            <tbody>
                            <?php foreach (array_slice($inventoryAlerts, 0, 8) as $row): ?>
                                <tr>
                                    <td><?= e((string) ($row['name'] ?? '')) ?></td>
                                    <td><?= e((string) ($row['stock_qty'] ?? 0)) ?> <?= e((string) ($row['unit'] ?? '')) ?></td>
                                    <td><?= e((string) ($row['min_stock'] ?? 0)) ?></td>
                                    <td><?= e(format_date($row['expiry_date'] ?? null)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
window.appCharts = <?= json_encode($appCharts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
