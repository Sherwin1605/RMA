<?php
$isEdit = $combo !== null;
$val = static fn (string $k, string $d = ''): string => old($k, (string) ($combo[$k] ?? $d));
$rows = $items;
while (count($rows) < max(5, count($items) + 1)) {
    $rows[] = ['menu_item_id' => 0, 'quantity' => 1];
}
$activeValue = old('is_active', $isEdit ? (string) $combo['is_active'] : '1');
?>
<div class="admin-head">
    <div>
        <h1><?= $isEdit ? 'Sửa combo ' . e((string) $combo['code']) : 'Thêm combo' ?></h1>
        <p>Giá là giá trọn combo. Chọn món từ thực đơn đang bán, mỗi món một dòng kèm số lượng.</p>
    </div>
    <a class="btn-ra btn-ra--ghost" href="<?= url('/admin/combos') ?>"><i data-lucide="arrow-left" aria-hidden="true"></i> Danh sách</a>
</div>

<form method="post" action="<?= url($isEdit ? '/admin/combos/' . (int) $combo['id'] : '/admin/combos') ?>" enctype="multipart/form-data" class="combo-form" novalidate>
    <?= csrf_field() ?>
    <section class="panel-ra form-ra">
        <h2 class="panel-ra__title">Thông tin combo</h2>
        <div class="form-grid-3">
            <div class="field">
                <label for="code">Mã combo</label>
                <input id="code" name="code" maxlength="20" required value="<?= e($val('code')) ?>"<?= invalid_attr('code') ?>>
                <?= field_error('code') ?>
            </div>
            <div class="field combo-form__wide">
                <label for="name">Tên combo</label>
                <input id="name" name="name" maxlength="150" required value="<?= e($val('name')) ?>"<?= invalid_attr('name') ?>>
                <?= field_error('name') ?>
            </div>
            <div class="field">
                <label for="segment">Phân khúc</label>
                <select id="segment" name="segment">
                    <?php foreach (\App\Models\Combo::SEGMENTS as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= selected($val('segment', 'medium'), $key) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="price">Giá combo (VND)</label>
                <input id="price" name="price" type="number" min="1000" step="1000" required value="<?= e(($p = $val('price')) !== '' ? (string) (int) round((float) $p) : '') ?>"<?= invalid_attr('price') ?>>
                <?= field_error('price') ?>
            </div>
            <div class="field">
                <label for="sort_order">Thứ tự hiển thị</label>
                <input id="sort_order" name="sort_order" type="number" min="0" value="<?= e($val('sort_order', '0')) ?>">
            </div>
            <div class="field">
                <label for="min_people">Số khách tối thiểu</label>
                <input id="min_people" name="min_people" type="number" min="1" max="50" required value="<?= e($val('min_people', '2')) ?>"<?= invalid_attr('min_people') ?>>
                <?= field_error('min_people') ?>
            </div>
            <div class="field">
                <label for="max_people">Số khách tối đa</label>
                <input id="max_people" name="max_people" type="number" min="1" max="50" required value="<?= e($val('max_people', '4')) ?>"<?= invalid_attr('max_people') ?>>
                <?= field_error('max_people') ?>
            </div>
            <div class="field">
                <label for="style">Phong cách</label>
                <input id="style" name="style" maxlength="80" value="<?= e($val('style')) ?>" placeholder="Gia đình, Hải sản...">
            </div>
        </div>
        <div class="field">
            <label for="occasion">Dịp phù hợp</label>
            <input id="occasion" name="occasion" maxlength="150" value="<?= e($val('occasion')) ?>" placeholder="Sinh nhật, họp mặt cuối tuần...">
        </div>
        <div class="field">
            <label for="description">Mô tả</label>
            <textarea id="description" name="description" rows="3"><?= e($val('description')) ?></textarea>
        </div>
        <div class="form-grid-2">
            <div class="field">
                <label for="image">Ảnh combo <span class="hint">(JPEG/PNG/WebP, tối đa 5 MB)</span></label>
                <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
            </div>
            <?php if ($isEdit && !empty($combo['image_path'])): ?>
                <img class="thumb-sm" style="width:120px;height:80px" src="<?= e(dish_image($combo['image_path'])) ?>" alt="Ảnh hiện tại">
            <?php endif; ?>
        </div>
        <input type="hidden" name="is_active" value="0">
        <label class="check"><input type="checkbox" name="is_active" value="1" <?= $activeValue !== '0' ? 'checked' : '' ?>> Mở bán trên website</label>
    </section>

    <section class="panel-ra form-ra">
        <div class="panel-ra__head">
            <h2 class="panel-ra__title">Món trong combo</h2>
            <span class="hint" id="comboTotal" aria-live="polite"></span>
        </div>
        <?= field_error('items') ?>
        <div class="combo-items" id="comboItems">
            <?php foreach ($rows as $i => $row): ?>
                <div class="combo-item-row" data-row>
                    <div class="field">
                        <label class="visually-hidden" for="item_<?= $i ?>">Món <?= $i + 1 ?></label>
                        <select id="item_<?= $i ?>" name="items[<?= $i ?>][menu_item_id]" data-item>
                            <option value="0">— Chọn món —</option>
                            <?php foreach ($menuItems as $m): ?>
                                <option value="<?= (int) $m['id'] ?>" data-price="<?= (float) $m['price'] ?>" <?= (int) $row['menu_item_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e((string) $m['name']) ?> · <?= e(format_money($m['price'])) ?><?= (int) ($m['is_active'] ?? 1) === 1 ? '' : ' (đang ẩn)' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="visually-hidden" for="qty_<?= $i ?>">Số lượng món <?= $i + 1 ?></label>
                        <input id="qty_<?= $i ?>" name="items[<?= $i ?>][quantity]" type="number" min="1" max="50" value="<?= max(1, (int) $row['quantity']) ?>" data-qty>
                    </div>
                    <button class="btn-ra btn-ra--ghost btn-ra--sm" type="button" data-remove aria-label="Xoá dòng <?= $i + 1 ?>"><i data-lucide="x" aria-hidden="true"></i></button>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="actions-ra">
            <button class="btn-ra btn-ra--outline btn-ra--sm" type="button" id="addComboRow"><i data-lucide="plus" aria-hidden="true"></i> Thêm dòng</button>
        </div>
    </section>

    <div class="actions-ra">
        <button class="btn-ra btn-ra--accent" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Thêm combo' ?></button>
        <a class="btn-ra btn-ra--ghost" href="<?= url('/admin/combos') ?>">Huỷ</a>
    </div>
</form>

<script>
(function () {
    var wrap = document.getElementById('comboItems');
    var total = document.getElementById('comboTotal');
    var money = function (n) { return new Intl.NumberFormat('vi-VN').format(n) + ' ₫'; };
    function recalc() {
        var sum = 0, count = 0;
        wrap.querySelectorAll('[data-row]').forEach(function (row) {
            var sel = row.querySelector('[data-item]');
            var opt = sel.options[sel.selectedIndex];
            if (sel.value !== '0') { count++; sum += Number(opt.dataset.price || 0) * Math.max(1, Number(row.querySelector('[data-qty]').value) || 1); }
        });
        total.textContent = count ? count + ' món · giá lẻ cộng lại ' + money(sum) : 'Chưa chọn món';
    }
    function renumber() {
        wrap.querySelectorAll('[data-row]').forEach(function (row, i) {
            row.querySelectorAll('select, input').forEach(function (el) { el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']'); });
        });
    }
    document.getElementById('addComboRow').addEventListener('click', function () {
        var rows = wrap.querySelectorAll('[data-row]');
        var clone = rows[rows.length - 1].cloneNode(true);
        clone.querySelector('[data-item]').value = '0';
        clone.querySelector('[data-qty]').value = '1';
        clone.querySelectorAll('[id]').forEach(function (el) { el.id = el.id.replace(/_\d+$/, '_' + rows.length); });
        clone.querySelectorAll('label[for]').forEach(function (el) { el.htmlFor = el.htmlFor.replace(/_\d+$/, '_' + rows.length); });
        wrap.appendChild(clone);
        renumber(); recalc();
        if (window.lucide) window.lucide.createIcons();
    });
    wrap.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-remove]');
        if (!btn) return;
        var rows = wrap.querySelectorAll('[data-row]');
        var row = btn.closest('[data-row]');
        if (rows.length > 1) row.remove(); else { row.querySelector('[data-item]').value = '0'; }
        renumber(); recalc();
    });
    wrap.addEventListener('change', recalc);
    wrap.addEventListener('input', recalc);
    recalc();
})();
</script>
