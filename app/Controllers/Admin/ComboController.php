<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Response;
use App\Core\Validator;
use App\Models\Combo;
use App\Services\Uploader;

/** Quản lý combo bàn & tiệc. */
final class ComboController extends Controller
{
    private const OLD_ITEMS = '_old_combo_items';

    public function index(): void
    {
        // menu.view cũng được cấp cho vai trò khách hàng, nên trang quản trị yêu cầu menu.manage.
        $this->requirePermission('menu.manage');
        $combos = Combo::all(false);
        $this->view('admin/combos/index', [
            'title' => 'Combo',
            'combos' => $combos,
            'itemsByCombo' => Combo::itemsByCombo(array_map(static fn (array $c): int => (int) $c['id'], $combos)),
        ]);
    }

    public function create(): void
    {
        $this->requirePermission('menu.manage');
        $this->form(null);
    }

    public function edit(string $id): void
    {
        $this->requirePermission('menu.manage');
        $this->form($this->find((int) $id));
    }

    public function store(): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        [$data, $items] = $this->validated(null, '/admin/combos/create');
        $data['image_path'] = $this->upload(null, '/admin/combos/create');
        $id = Combo::save(null, $data, $items);
        $this->audit('combo.create', 'combos', $id, null, ['code' => $data['code'], 'items' => count($items)]);
        Flash::set('success', 'Đã thêm combo ' . $data['code'] . '.');
        Response::redirect('/admin/combos');
    }

    public function update(string $id): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        $combo = $this->find((int) $id);
        [$data, $items] = $this->validated((int) $id, '/admin/combos/' . (int) $id . '/edit');
        $data['image_path'] = $this->upload($combo['image_path'] ?? null, '/admin/combos/' . (int) $id . '/edit');
        Combo::save((int) $id, $data, $items);
        $this->audit('combo.update', 'combos', (int) $id, ['code' => $combo['code']], ['code' => $data['code'], 'items' => count($items)]);
        Flash::set('success', 'Đã cập nhật combo ' . $data['code'] . '.');
        Response::redirect('/admin/combos');
    }

    public function toggle(string $id): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        $combo = $this->find((int) $id);
        $new = (int) $combo['is_active'] === 1 ? 0 : 1;
        Database::execute('UPDATE combos SET is_active = %s, updated_at = CURRENT_TIMESTAMP WHERE id = %s', [$new, (int) $id]);
        $this->audit('combo.toggle', 'combos', (int) $id, ['is_active' => (int) $combo['is_active']], ['is_active' => $new]);
        Flash::set('success', $new === 1 ? 'Đã mở bán combo.' : 'Đã ẩn combo.');
        Response::redirect('/admin/combos');
    }

    private function form(?array $combo): void
    {
        $oldItems = $_SESSION[self::OLD_ITEMS] ?? null;
        unset($_SESSION[self::OLD_ITEMS]);
        $items = is_array($oldItems) ? $oldItems : ($combo !== null ? array_map(
            static fn (array $r): array => ['menu_item_id' => (int) $r['menu_item_id'], 'quantity' => (int) $r['quantity']],
            Combo::itemsFor((int) $combo['id']),
        ) : []);
        $this->view('admin/combos/form', [
            'title' => $combo !== null ? 'Sửa combo' : 'Thêm combo',
            'combo' => $combo,
            'items' => $items,
            'menuItems' => $this->menuOptions(array_column($items, 'menu_item_id')),
        ]);
    }

    /** Món đang bán, cộng các món combo đang dùng dù đã ẩn (để không bị mất khi lưu). */
    private function menuOptions(array $keepIds): array
    {
        $keepIds = array_values(array_filter(array_map('intval', $keepIds)));
        $extra = $keepIds !== [] ? ' OR m.id IN (' . implode(',', array_fill(0, count($keepIds), '%s')) . ')' : '';
        return Database::fetchAll(
            'SELECT m.id, m.name, m.price, m.is_active, c.name AS category_name FROM menu_items m
             LEFT JOIN menu_categories c ON c.id = m.category_id WHERE m.is_active = 1' . $extra . ' ORDER BY c.sort_order, m.name',
            $keepIds,
        );
    }

    /** @return array{0: array, 1: array<int, array{menu_item_id:int, quantity:int}>} */
    private function validated(?int $id, string $back): array
    {
        $input = $_POST;
        $v = new Validator($input, [
            'code' => 'Mã combo', 'name' => 'Tên combo', 'segment' => 'Phân khúc', 'price' => 'Giá',
            'min_people' => 'Số khách tối thiểu', 'max_people' => 'Số khách tối đa',
        ]);
        $v->required('code')->max('code', 20)->required('name')->max('name', 150)
            ->required('segment')->in('segment', array_keys(Combo::SEGMENTS))
            ->required('price')->numeric('price')
            ->required('min_people')->integer('min_people')->required('max_people')->integer('max_people');

        $code = strtoupper(trim((string) ($input['code'] ?? '')));
        $price = (float) ($input['price'] ?? 0);
        $min = (int) ($input['min_people'] ?? 0);
        $max = (int) ($input['max_people'] ?? 0);
        if (($input['price'] ?? '') !== '' && $price <= 0) {
            $v->errors['price'][] = 'Giá combo phải lớn hơn 0.';
        }
        if ($min < 1 || $max > 50 || $min > $max) {
            $v->errors['max_people'][] = 'Số khách phải thoả 1 ≤ tối thiểu ≤ tối đa ≤ 50.';
        }
        if ($code !== '' && !preg_match('/^[A-Z0-9_-]+$/', $code)) {
            $v->errors['code'][] = 'Mã combo chỉ gồm chữ không dấu, số, gạch ngang.';
        }
        if ($code !== '') {
            $dup = Database::fetchOne('SELECT id FROM combos WHERE UPPER(code) = %s' . ($id !== null ? ' AND id <> %s' : ''), $id !== null ? [$code, $id] : [$code]);
            if ($dup !== null) {
                $v->errors['code'][] = 'Mã combo ' . $code . ' đã tồn tại.';
            }
        }

        $items = [];
        $seen = [];
        foreach ((array) ($input['items'] ?? []) as $row) {
            $menuId = (int) ($row['menu_item_id'] ?? 0);
            if ($menuId <= 0) {
                continue; // dòng trống
            }
            $qty = (int) ($row['quantity'] ?? 1);
            if ($qty < 1 || $qty > 50) {
                $v->errors['items'][] = 'Số lượng mỗi món phải từ 1 đến 50.';
            }
            if (isset($seen[$menuId])) {
                $v->errors['items'][] = 'Một món chỉ được chọn một lần, hãy tăng số lượng thay vì thêm dòng trùng.';
            }
            $seen[$menuId] = true;
            $items[] = ['menu_item_id' => $menuId, 'quantity' => max(1, $qty)];
        }
        if ($items === []) {
            $v->errors['items'][] = 'Combo cần ít nhất một món.';
        } elseif (count(Database::fetchAll('SELECT id FROM menu_items WHERE id IN (' . implode(',', array_fill(0, count($seen), '%s')) . ')', array_keys($seen))) !== count($seen)) {
            $v->errors['items'][] = 'Có món không còn tồn tại trong thực đơn.';
        }
        if (isset($v->errors['items'])) {
            $v->errors['items'] = array_values(array_unique($v->errors['items']));
        }

        if (!$v->passes()) {
            Flash::keepOld($input);
            $_SESSION[self::OLD_ITEMS] = $items;
            $this->errors($v->errors());
            Response::redirect($back);
        }
        return [[
            'code' => $code,
            'name' => trim((string) $input['name']),
            'segment' => (string) $input['segment'],
            'price' => $price,
            'min_people' => $min,
            'max_people' => $max,
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'style' => trim((string) ($input['style'] ?? '')) ?: null,
            'occasion' => trim((string) ($input['occasion'] ?? '')) ?: null,
            'is_active' => isset($input['is_active']) && (string) $input['is_active'] !== '0' ? 1 : 0,
            'sort_order' => max(0, (int) ($input['sort_order'] ?? 0)),
        ], $items];
    }

    private function upload(?string $current, string $back): ?string
    {
        $file = $_FILES['image'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $current;
        }
        try {
            return Uploader::store($file, 'combos');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
            Response::redirect($back);
        }
        return $current;
    }

    private function find(int $id): array
    {
        $combo = Combo::find($id);
        if ($combo === null) {
            Response::abort(404, 'Combo không tồn tại.');
        }
        return $combo;
    }
}
