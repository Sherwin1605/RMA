<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Quản lý thực đơn</h1>
        <p class="text-muted small mb-0"><?= count($items) ?> món</p>
    </div>
    <a class="btn btn-app" href="<?= url('/admin/menu/create') ?>">+ Thêm món</a>
</div>

<div class="card app-card mb-3">
    <div class="card-body">
        <form method="get" action="<?= url('/admin/menu') ?>" class="row g-2">
            <div class="col-md-4">
                <input class="form-control" name="q" value="<?= e((string) ($filters['q'] ?? '')) ?>" placeholder="Tên món">
            </div>
            <div class="col-md-3">
                <select class="form-select" name="category">
                    <option value="0">Tất cả nhóm món</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) ($category['id'] ?? 0) ?>" <?= selected($filters['category'] ?? 0, $category['id'] ?? 0) ?>><?= e((string) ($category['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-app w-100" type="submit">Lọc</button></div>
            <div class="col-md-3"><a class="btn btn-outline-secondary w-100" href="<?= url('/admin/menu') ?>">Đặt lại</a></div>
        </form>
    </div>
</div>

<div class="card app-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>ID</th><th>Món</th><th>Nhóm món</th><th>Giá</th><th>Trạng thái</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?= (int) ($item['id'] ?? 0) ?></td>
                        <td>
                            <div class="dish-cell">
                                <img class="thumb-sm" src="<?= e(dish_image($item['image_path'] ?? null)) ?>" alt="" width="48" height="48" loading="lazy">
                                <div>
                                    <div class="fw-semibold"><?= e((string) ($item['name'] ?? '')) ?></div>
                                    <div class="small text-muted"><?= e(truncate((string) ($item['description'] ?? ''), 80)) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?= e((string) ($item['category_name'] ?? '')) ?></td>
                        <td><?= e(format_money($item['price'] ?? 0)) ?></td>
                        <td><?= status_badge((int) ($item['is_active'] ?? 0) === 1 ? 'active' : 'inactive') ?></td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-secondary" href="<?= url('/admin/menu/' . (int) ($item['id'] ?? 0) . '/edit') ?>">Sửa</a>
                            <form method="post" action="<?= url('/admin/menu/' . (int) ($item['id'] ?? 0) . '/toggle') ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm btn-outline-warning" type="submit"><?= (int) ($item['is_active'] ?? 0) === 1 ? 'Ẩn' : 'Bật' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
