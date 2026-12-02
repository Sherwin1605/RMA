<?php $segments = \App\Models\Combo::SEGMENTS; $canManage = \App\Core\Auth::can('menu.manage'); ?>
<div class="admin-head">
    <div>
        <h1>Combo bàn &amp; tiệc</h1>
        <p><?= count($combos) ?> combo · combo ẩn không hiển thị trên website và trợ lý AI.</p>
    </div>
    <?php if ($canManage): ?>
        <a class="btn-ra btn-ra--accent" href="<?= url('/admin/combos/create') ?>"><i data-lucide="plus" aria-hidden="true"></i> Thêm combo</a>
    <?php endif; ?>
</div>

<div class="table-wrap">
    <table class="table-ra">
        <thead><tr><th>Combo</th><th>Phân khúc</th><th>Số khách</th><th>Món</th><th class="num">Giá</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($combos as $c): ?>
            <?php $items = $itemsByCombo[(int) $c['id']] ?? []; ?>
            <tr>
                <td>
                    <div class="dish-cell">
                        <img class="thumb-sm" src="<?= e(dish_image($c['image_path'] ?? null)) ?>" alt="" width="48" height="48" loading="lazy">
                        <div><strong><?= e((string) $c['name']) ?></strong><div class="small text-muted"><?= e((string) $c['code']) ?></div></div>
                    </div>
                </td>
                <td><?= e($segments[$c['segment']] ?? (string) $c['segment']) ?></td>
                <td><?= (int) $c['min_people'] ?>–<?= (int) $c['max_people'] ?></td>
                <td class="small"><?= e(implode(', ', array_map(static fn (array $i): string => (int) $i['quantity'] . '× ' . $i['resolved_name'], array_slice($items, 0, 3)))) ?><?= count($items) > 3 ? ' +' . (count($items) - 3) : '' ?></td>
                <td class="num"><?= e(format_money($c['price'])) ?></td>
                <td><?= status_pill((int) $c['is_active'] === 1 ? 'active' : 'inactive') ?></td>
                <td class="num">
                    <?php if ($canManage): ?>
                        <div class="actions-ra" style="justify-content:flex-end; flex-wrap:nowrap">
                            <a class="btn-ra btn-ra--ghost btn-ra--sm" href="<?= url('/admin/combos/' . (int) $c['id'] . '/edit') ?>">Sửa</a>
                            <form method="post" action="<?= url('/admin/combos/' . (int) $c['id'] . '/toggle') ?>">
                                <?= csrf_field() ?>
                                <button class="btn-ra btn-ra--outline btn-ra--sm" type="submit"><?= (int) $c['is_active'] === 1 ? 'Ẩn' : 'Mở bán' ?></button>
                            </form>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
