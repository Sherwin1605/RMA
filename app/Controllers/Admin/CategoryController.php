<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Response;
use App\Core\Validator;

/** Quản lý nhóm món (menu_categories). */
final class CategoryController extends Controller
{
    public function index(): void
    {
        // menu.view cũng được cấp cho vai trò khách hàng, nên trang quản trị yêu cầu menu.manage.
        $this->requirePermission('menu.manage');
        $categories = Database::fetchAll(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM menu_items m WHERE m.category_id = c.id) AS item_count,
                    (SELECT COUNT(*) FROM menu_items m WHERE m.category_id = c.id AND m.is_active = 1) AS active_count
             FROM menu_categories c ORDER BY c.sort_order, c.name'
        );
        $this->view('admin/categories/index', ['title' => 'Nhóm món', 'categories' => $categories]);
    }

    public function create(): void
    {
        $this->requirePermission('menu.manage');
        $this->view('admin/categories/form', ['title' => 'Thêm nhóm món', 'category' => null]);
    }

    public function store(): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        $data = $this->validated(null, '/admin/categories/create');
        $id = (int) (Database::fetchOne(
            'INSERT INTO menu_categories (name, slug, sort_order, is_active) VALUES (%s, %s, %s, %s) RETURNING id',
            [$data['name'], $this->uniqueSlug($data['name'], null), $data['sort_order'], $data['is_active']],
        )['id'] ?? 0);
        $this->audit('category.create', 'menu_categories', $id, null, $data);
        Flash::set('success', 'Đã thêm nhóm món “' . $data['name'] . '”.');
        Response::redirect('/admin/categories');
    }

    public function edit(string $id): void
    {
        $this->requirePermission('menu.manage');
        $this->view('admin/categories/form', ['title' => 'Sửa nhóm món', 'category' => $this->find((int) $id)]);
    }

    public function update(string $id): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        $category = $this->find((int) $id);
        $data = $this->validated((int) $id, '/admin/categories/' . (int) $id . '/edit');
        if ($data['is_active'] === 0 && $this->activeItems((int) $id) > 0) {
            Flash::set('error', 'Nhóm còn món đang bán, hãy ẩn hoặc chuyển các món trước khi ẩn nhóm.');
            Response::redirect('/admin/categories/' . (int) $id . '/edit');
        }
        Database::execute(
            'UPDATE menu_categories SET name = %s, slug = %s, sort_order = %s, is_active = %s WHERE id = %s',
            [$data['name'], $this->uniqueSlug($data['name'], (int) $id), $data['sort_order'], $data['is_active'], (int) $id],
        );
        $this->audit('category.update', 'menu_categories', (int) $id, ['name' => $category['name']], $data);
        Flash::set('success', 'Đã cập nhật nhóm món.');
        Response::redirect('/admin/categories');
    }

    public function toggle(string $id): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        $category = $this->find((int) $id);
        $new = (int) $category['is_active'] === 1 ? 0 : 1;
        if ($new === 0 && $this->activeItems((int) $id) > 0) {
            Flash::set('error', 'Nhóm còn món đang bán, chưa thể ẩn nhóm “' . $category['name'] . '”.');
            Response::redirect('/admin/categories');
        }
        Database::execute('UPDATE menu_categories SET is_active = %s WHERE id = %s', [$new, (int) $id]);
        $this->audit('category.toggle', 'menu_categories', (int) $id, ['is_active' => (int) $category['is_active']], ['is_active' => $new]);
        Flash::set('success', $new === 1 ? 'Đã hiện nhóm món.' : 'Đã ẩn nhóm món.');
        Response::redirect('/admin/categories');
    }

    /** @return array{name:string, sort_order:int, is_active:int} */
    private function validated(?int $id, string $back): array
    {
        $input = $_POST;
        $validator = new Validator($input, ['name' => 'Tên nhóm', 'sort_order' => 'Thứ tự']);
        $validator->required('name')->min('name', 2)->max('name', 80);
        if (trim((string) ($input['sort_order'] ?? '')) !== '') {
            $validator->integer('sort_order');
        }
        $name = trim((string) ($input['name'] ?? ''));
        $sort = (int) ($input['sort_order'] ?? 0);
        if ($sort < 0) {
            $validator->errors['sort_order'][] = 'Thứ tự phải từ 0 trở lên.';
        }
        if ($name !== '') {
            $dup = Database::fetchOne(
                'SELECT id FROM menu_categories WHERE LOWER(name) = LOWER(%s)' . ($id !== null ? ' AND id <> %s' : ''),
                $id !== null ? [$name, $id] : [$name],
            );
            if ($dup !== null) {
                $validator->errors['name'][] = 'Tên nhóm “' . $name . '” đã tồn tại.';
            }
        }
        if (!$validator->passes()) {
            Flash::keepOld($input);
            $this->errors($validator->errors());
            Response::redirect($back);
        }
        return ['name' => $name, 'sort_order' => $sort, 'is_active' => isset($input['is_active']) && (string) $input['is_active'] !== '0' ? 1 : 0];
    }

    private function find(int $id): array
    {
        $category = Database::fetchOne('SELECT * FROM menu_categories WHERE id = %s', [$id]);
        if ($category === null) {
            Response::abort(404, 'Nhóm món không tồn tại.');
        }
        return $category;
    }

    private function activeItems(int $id): int
    {
        return (int) (Database::fetchOne('SELECT COUNT(*) AS n FROM menu_items WHERE category_id = %s AND is_active = 1', [$id])['n'] ?? 0);
    }

    private function uniqueSlug(string $name, ?int $id): string
    {
        $name = strtr($name, ['đ' => 'd', 'Đ' => 'D']);
        if (class_exists(\Normalizer::class)) {
            $ascii = preg_replace('/[\x{0300}-\x{036f}]/u', '', \Normalizer::normalize($name, \Normalizer::FORM_D) ?: $name) ?? $name;
        } else {
            $ascii = (string) (@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name);
        }
        $ascii = strtolower($ascii);
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-') ?: 'nhom';
        $base = substr($base, 0, 70);
        $slug = $base;
        for ($i = 2; ; $i++) {
            $taken = Database::fetchOne(
                'SELECT id FROM menu_categories WHERE slug = %s' . ($id !== null ? ' AND id <> %s' : ''),
                $id !== null ? [$slug, $id] : [$slug],
            );
            if ($taken === null) {
                return $slug;
            }
            $slug = $base . '-' . $i;
        }
    }
}
