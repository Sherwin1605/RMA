<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Biến động tồn kho</h1>
        <p class="text-muted small mb-0">Ghi nhận nhập/xuất/adjust và cập nhật tồn kho.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= url('/admin/inventory') ?>">← Danh sách</a>
</div>

<div class="card app-card mb-3">
    <div class="card-body">
        <h2 class="h6 text-uppercase text-muted mb-3">Ghi nhận biến động</h2>
        <form method="post" action="<?= url('/admin/inventory/movements') ?>" class="row g-2">
            <?= csrf_field() ?>
            <div class="col-md-4">
                <select class="form-select" name="ingredient_id" required>
                    <option value="">Chọn nguyên liệu</option>
                    <?php foreach ($ingredients ?? [] as $ingredient): ?>
                        <option value="<?= (int) ($ingredient['id'] ?? 0) ?>"><?= e((string) ($ingredient['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select class="form-select" name="type" required>
                    <option value="in">Nhập</option>
                    <option value="out">Xuất</option>
                    <option value="adjust">Điều chỉnh</option>
                </select>
            </div>
            <div class="col-md-2"><input class="form-control" type="number" step="0.01" min="0.01" name="quantity" placeholder="Số lượng" required></div>
            <div class="col-md-3"><input class="form-control" name="note" placeholder="Ghi chú"></div>
            <div class="col-md-1"><button class="btn btn-app w-100" type="submit">Lưu</button></div>
        </form>
        <?php $suppliers = $suppliers ?? []; ?>
    </div>
</div>

<div class="card app-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Thời gian</th><th>Nguyên liệu</th><th>Loại</th><th>Số lượng</th><th>ĐV</th><th>Ghi chú</th><th>Người thực hiện</th></tr></thead>
                <tbody>
                <?php foreach ($movements as $movement): ?>
                    <tr>
                        <td><?= e(format_date($movement['created_at'] ?? null, 'd/m/Y H:i')) ?></td>
                        <td><?= e((string) ($movement['ingredient_name'] ?? '')) ?></td>
                        <td><?= e((string) ($movement['type'] ?? '')) ?></td>
                        <td><?= e((string) ($movement['quantity'] ?? 0)) ?></td>
                        <td><?= e((string) ($movement['unit'] ?? '')) ?></td>
                        <td class="small text-muted"><?= e((string) ($movement['note'] ?? '')) ?></td>
                        <td><?= e((string) ($movement['user_name'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
