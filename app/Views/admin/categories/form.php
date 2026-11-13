<?php
$isEdit = $category !== null;
$activeValue = old('is_active', $isEdit ? (string) $category['is_active'] : '1');
?>
<div class="admin-head">
    <div>
        <h1><?= $isEdit ? 'Sửa nhóm “' . e((string) $category['name']) . '”' : 'Thêm nhóm món' ?></h1>
        <p>Tên nhóm hiển thị ở bộ lọc trang thực đơn và menu “Thực đơn” trên đầu trang.</p>
    </div>
    <a class="btn-ra btn-ra--ghost" href="<?= url('/admin/categories') ?>"><i data-lucide="arrow-left" aria-hidden="true"></i> Danh sách</a>
</div>

<form method="post" action="<?= url($isEdit ? '/admin/categories/' . (int) $category['id'] : '/admin/categories') ?>" class="panel-ra form-ra" style="max-width: 640px" novalidate>
    <?= csrf_field() ?>
    <div class="field">
        <label for="name">Tên nhóm</label>
        <input id="name" name="name" maxlength="80" required value="<?= e(old('name', (string) ($category['name'] ?? ''))) ?>"<?= invalid_attr('name') ?>>
        <?= field_error('name') ?>
    </div>
    <div class="field">
        <label for="sort_order">Thứ tự hiển thị</label>
        <input id="sort_order" name="sort_order" type="number" min="0" step="1" value="<?= e(old('sort_order', (string) ($category['sort_order'] ?? '0'))) ?>"<?= invalid_attr('sort_order') ?>>
        <?= field_error('sort_order') ?: '<span class="hint">Số nhỏ hiển thị trước.</span>' ?>
    </div>
    <input type="hidden" name="is_active" value="0">
    <label class="check"><input type="checkbox" name="is_active" value="1" <?= $activeValue !== '0' ? 'checked' : '' ?>> Hiển thị nhóm trên website</label>
    <div class="actions-ra">
        <button class="btn-ra btn-ra--accent" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Thêm nhóm' ?></button>
        <a class="btn-ra btn-ra--ghost" href="<?= url('/admin/categories') ?>">Huỷ</a>
    </div>
</form>
