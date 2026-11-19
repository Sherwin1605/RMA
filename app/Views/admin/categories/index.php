<div class="admin-head">
    <div>
        <h1>Nhóm món</h1>
        <p><?= count($categories) ?> nhóm · thứ tự nhỏ hiển thị trước trên trang thực đơn.</p>
    </div>
    <?php if (\App\Core\Auth::can('menu.manage')): ?>
        <a class="btn-ra btn-ra--accent" href="<?= url('/admin/categories/create') ?>"><i data-lucide="plus" aria-hidden="true"></i> Thêm nhóm</a>
    <?php endif; ?>
</div>

<div class="table-wrap">
    <table class="table-ra">
        <thead><tr><th class="num">Thứ tự</th><th>Tên nhóm</th><th>Trang thực đơn</th><th class="num">Số món</th><th class="num">Đang bán</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($categories as $c): ?>
            <tr>
                <td class="num"><?= (int) $c['sort_order'] ?></td>
                <td><strong><?= e((string) $c['name']) ?></strong></td>
                <td><a href="<?= url('/menu?category=' . (int) $c['id']) ?>" target="_blank" rel="noopener">Xem</a></td>
                <td class="num"><?= (int) $c['item_count'] ?></td>
                <td class="num"><?= (int) $c['active_count'] ?></td>
                <td><?= status_pill((int) $c['is_active'] === 1 ? 'active' : 'inactive') ?></td>
                <td class="num">
                    <?php if (\App\Core\Auth::can('menu.manage')): ?>
                        <div class="actions-ra" style="justify-content:flex-end">
                            <a class="btn-ra btn-ra--ghost btn-ra--sm" href="<?= url('/admin/categories/' . (int) $c['id'] . '/edit') ?>">Sửa</a>
                            <form method="post" action="<?= url('/admin/categories/' . (int) $c['id'] . '/toggle') ?>">
                                <?= csrf_field() ?>
                                <button class="btn-ra btn-ra--outline btn-ra--sm" type="submit"><?= (int) $c['is_active'] === 1 ? 'Ẩn' : 'Hiện' ?></button>
                            </form>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
