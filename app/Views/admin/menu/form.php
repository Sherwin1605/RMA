<?php $isEdit = $item !== null; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0"><?= $isEdit ? 'Sửa món' : 'Thêm món' ?></h1>
        <p class="text-muted small mb-0">Điền thông tin món và tải lên ảnh (JPEG/PNG/WebP, tối đa 5 MB).</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= url('/admin/menu') ?>">← Danh sách</a>
</div>

<div class="card app-card">
    <div class="card-body">
        <form method="post" action="<?= $isEdit ? url('/admin/menu/' . (int) ($item['id'] ?? 0)) : url('/admin/menu') ?>" enctype="multipart/form-data" class="row g-3">
            <?= csrf_field() ?>
            <div class="col-md-8">
                <label class="form-label" for="name">Tên món</label>
                <input class="form-control" id="name" name="name" value="<?= e(old('name', (string) ($item['name'] ?? ''))) ?>" required minlength="2" maxlength="150">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="category_id">Nhóm món</label>
                <select class="form-select" id="category_id" name="category_id" required>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) ($category['id'] ?? 0) ?>" <?= selected(old('category_id', $item['category_id'] ?? 0), $category['id'] ?? 0) ?>><?= e((string) ($category['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="price">Giá (VND)</label>
                <input class="form-control" id="price" name="price" type="number" min="0" step="1000" value="<?= e(old('price', (string) ($item['price'] ?? ''))) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="prep_time">Thời gian chuẩn bị (phút)</label>
                <input class="form-control" id="prep_time" name="prep_time" type="number" min="0" value="<?= e(old('prep_time', (string) ($item['prep_time'] ?? ''))) ?>">
            </div>
            <div class="col-12">
                <label class="form-label" for="description">Mô tả</label>
                <textarea class="form-control" id="description" name="description" rows="3"><?= e(old('description', (string) ($item['description'] ?? ''))) ?></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="image">Ảnh món</label>
                <input class="form-control" id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
                <?php if (!empty($item['image_path'])): ?>
                    <div class="form-text">Ảnh hiện tại: <img src="<?= e(url((string) $item['image_path'])) ?>" alt="current" style="max-width: 120px; max-height: 80px;"></div>
                <?php endif; ?>
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= checked(old('is_active', $item['is_active'] ?? 1), 1) ?>>
                    <label class="form-check-label" for="is_active">Đang bán</label>
                </div>
            </div>
            <div class="col-12 d-flex gap-2">
                <button class="btn btn-app" type="submit"><?= $isEdit ? 'Cập nhật' : 'Thêm món' ?></button>
                <a class="btn btn-outline-secondary" href="<?= url('/admin/menu') ?>">Hủy</a>
            </div>
        </form>
    </div>
</div>
