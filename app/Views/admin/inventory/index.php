<?php
/** @var array $ingredients @var array $summary @var bool $lowOnly @var string $q */
$today = new DateTimeImmutable('today');
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-0">Tồn kho nguyên liệu</h1>
        <p class="text-muted small mb-0">Số lượng còn trong kho so với mức tối thiểu cần giữ. Nguyên liệu dưới mức tối thiểu cần nhập thêm.</p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= url('/admin/inventory/movements') ?>">Lịch sử nhập/xuất</a>
        <?php if ($lowOnly): ?>
            <a class="btn btn-outline-secondary" href="<?= url('/admin/inventory') ?>">Xem tất cả</a>
        <?php else: ?>
            <a class="btn btn-app" href="<?= url('/admin/inventory?low=1') ?>">Chỉ xem cần nhập thêm</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-4"><div class="card app-card"><div class="card-body py-3"><div class="text-muted small">Tổng nguyên liệu</div><div class="h5 mb-0"><?= (int) ($summary['total'] ?? 0) ?></div></div></div></div>
    <div class="col-sm-4"><div class="card app-card"><div class="card-body py-3"><div class="text-muted small">Cần nhập thêm (dưới mức tối thiểu)</div><div class="h5 mb-0"><?= (int) ($summary['low'] ?? 0) ?></div></div></div></div>
    <div class="col-sm-4"><div class="card app-card"><div class="card-body py-3"><div class="text-muted small">Hết hạn trong 3 ngày tới</div><div class="h5 mb-0"><?= (int) ($summary['expiring'] ?? 0) ?></div></div></div></div>
</div>

<div class="card app-card">
    <div class="card-body">
        <form class="d-flex gap-2 mb-3" method="get" action="<?= url('/admin/inventory') ?>">
            <?php if ($lowOnly): ?><input type="hidden" name="low" value="1"><?php endif; ?>
            <label class="visually-hidden" for="inv-q">Tìm nguyên liệu</label>
            <input class="form-control" id="inv-q" name="q" value="<?= e($q ?? '') ?>" placeholder="Tìm nguyên liệu, ví dụ: thăn bò, tôm, sả...">
            <button class="btn btn-app" type="submit">Tìm</button>
        </form>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                <tr>
                    <th>Nguyên liệu</th>
                    <th>Đơn vị</th>
                    <th class="text-end">Tồn kho</th>
                    <th class="text-end">Mức tối thiểu</th>
                    <th>Trạng thái</th>
                    <th>Hạn sử dụng</th>
                    <th>Nhà cung cấp</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($ingredients === []): ?>
                    <tr><td colspan="7" class="text-muted">Không có nguyên liệu phù hợp.</td></tr>
                <?php endif; ?>
                <?php foreach ($ingredients as $row):
                    $stock = (float) ($row['stock_qty'] ?? 0);
                    $min = (float) ($row['min_stock'] ?? 0);
                    if ($stock <= 0) { $key = 'out'; $label = 'Hết hàng'; }
                    elseif ($stock <= $min) { $key = 'low'; $label = 'Cần nhập thêm'; }
                    else { $key = 'ok'; $label = 'Đủ dùng'; }
                    $expiry = !empty($row['expiry_date']) ? new DateTimeImmutable((string) $row['expiry_date']) : null;
                    $daysLeft = $expiry ? (int) $today->diff($expiry)->format('%r%a') : null;
                    $unit = (string) ($row['unit'] ?? '');
                ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e((string) ($row['name'] ?? '')) ?></div>
                            <div class="text-muted small">Dùng trong <?= (int) ($row['dish_count'] ?? 0) ?> món</div>
                        </td>
                        <td><?= e($unit) ?></td>
                        <td class="text-end"><?= e(format_qty($stock)) ?> <?= e($unit) ?></td>
                        <td class="text-end"><?= e(format_qty($min)) ?> <?= e($unit) ?></td>
                        <td><span class="badge-status badge-status--<?= $key ?>"><?= e($label) ?></span></td>
                        <td>
                            <?= e(format_date($row['expiry_date'] ?? null)) ?>
                            <?php if ($daysLeft !== null && $daysLeft < 0): ?>
                                <div class="small text-danger">Đã quá hạn</div>
                            <?php elseif ($daysLeft !== null && $daysLeft <= 3): ?>
                                <div class="small text-warning-emphasis">Còn <?= $daysLeft ?> ngày</div>
                            <?php endif; ?>
                        </td>
                        <td><?= e((string) ($row['supplier_name'] ?? '—')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
