<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\Uploader;

final class MenuController extends Controller
{
    public function request(): Request
    {
        return new Request();
    }

    public function index(): void
    {
        $this->requirePermission('menu.view');
        $q = trim((string) ($this->request()->input('q', '') ?? ''));
        $categoryId = (int) ($this->request()->input('category', 0) ?? 0);

        $sql = 'SELECT m.*, c.name AS category_name
                FROM menu_items m
                LEFT JOIN menu_categories c ON c.id = m.category_id
                WHERE 1 = 1';
        $params = [];
        if ($q !== '') {
            $sql .= ' AND m.name LIKE %s';
            $params[] = '%' . $q . '%';
        }
        if ($categoryId > 0) {
            $sql .= ' AND m.category_id = %s';
            $params[] = $categoryId;
        }
        $sql .= ' ORDER BY m.is_active DESC, m.category_id, m.name';

        $this->view('admin/menu/index', [
            'items' => Database::fetchAll($sql, $params),
            'categories' => Database::fetchAll('SELECT * FROM menu_categories ORDER BY sort_order, name'),
            'filters' => ['q' => $q, 'category' => $categoryId],
        ]);
    }

    public function create(): void
    {
        $this->requirePermission('menu.manage');
        $this->view('admin/menu/form', [
            'item' => null,
            'categories' => Database::fetchAll('SELECT * FROM menu_categories ORDER BY sort_order, name'),
        ]);
    }

    public function store(): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();

        $data = $_POST;
        $validator = new Validator($data, ['name' => 'Tên món', 'description' => 'Mô tả']);
        $validator->required('name')->min('name', 2)->max('name', 150)
            ->required('category_id')->numeric('category_id')
            ->required('price')->numeric('price');
        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/admin/menu/create');
        }

        $imagePath = null;
        $uploadFile = $_FILES['image'] ?? null;
        if (is_array($uploadFile) && (int) ($uploadFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $imagePath = Uploader::store($uploadFile, 'menu');
            } catch (\Throwable $e) {
                Flash::set('error', $e->getMessage());
                Response::redirect('/admin/menu/create');
            }
        }

        Database::execute(
            'INSERT INTO menu_items (category_id, name, description, price, image_path, prep_time, is_active)
             VALUES (%s, %s, %s, %s, %s, %s, 1)',
            [
                (int) $data['category_id'],
                trim((string) $data['name']),
                $data['description'] ?? null,
                (float) $data['price'],
                $imagePath,
                !empty($data['prep_time']) ? (int) $data['prep_time'] : null,
            ],
        );
        $id = (int) Database::lastId();
        $this->audit('menu.create', 'menu_items', $id, null, ['name' => $data['name']]);
        Flash::set('success', 'Đã thêm món vào thực đơn.');
        Response::redirect('/admin/menu');
    }

    public function edit(string $id): void
    {
        $this->requirePermission('menu.manage');
        $item = Database::fetchOne('SELECT * FROM menu_items WHERE id = %s', [(int) $id]);
        if ($item === null) {
            Response::abort(404, 'Món không tồn tại.');
        }
        $this->view('admin/menu/form', [
            'item' => $item,
            'categories' => Database::fetchAll('SELECT * FROM menu_categories ORDER BY sort_order, name'),
        ]);
    }

    public function update(string $id): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        $item = Database::fetchOne('SELECT * FROM menu_items WHERE id = %s', [(int) $id]);
        if ($item === null) {
            Response::abort(404, 'Món không tồn tại.');
        }

        $data = $_POST;
        $validator = new Validator($data, ['name' => 'Tên món']);
        $validator->required('name')->min('name', 2)->max('name', 150)
            ->required('category_id')->numeric('category_id')
            ->required('price')->numeric('price');
        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/admin/menu/' . $id . '/edit');
        }

        $imagePath = $item['image_path'];
        $uploadFile = $_FILES['image'] ?? null;
        if (is_array($uploadFile) && (int) ($uploadFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $imagePath = Uploader::store($uploadFile, 'menu');
            } catch (\Throwable $e) {
                Flash::set('error', $e->getMessage());
                Response::redirect('/admin/menu/' . $id . '/edit');
            }
        }

        Database::execute(
            'UPDATE menu_items SET category_id = %s, name = %s, description = %s, price = %s, image_path = %s, prep_time = %s, is_active = %s WHERE id = %s',
            [
                (int) $data['category_id'],
                trim((string) $data['name']),
                $data['description'] ?? null,
                (float) $data['price'],
                $imagePath,
                !empty($data['prep_time']) ? (int) $data['prep_time'] : null,
                $data['is_active'] ?? 1,
                (int) $id,
            ],
        );
        $this->audit('menu.update', 'menu_items', (int) $id, ['name' => $item['name']], ['name' => $data['name']]);
        Flash::set('success', 'Đã cập nhật món.');
        Response::redirect('/admin/menu');
    }

    public function toggle(string $id): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        $item = Database::fetchOne('SELECT id, name, is_active FROM menu_items WHERE id = %s', [(int) $id]);
        if ($item === null) {
            Response::abort(404, 'Món không tồn tại.');
        }
        $new = (int) $item['is_active'] === 1 ? 0 : 1;
        Database::execute('UPDATE menu_items SET is_active = %s WHERE id = %s', [$new, (int) $id]);
        $this->audit('menu.toggle', 'menu_items', (int) $id, ['is_active' => (int) $item['is_active']], ['is_active' => $new]);
        Flash::set('success', $new === 1 ? 'Đã bật món.' : 'Đã tạm ẩn món.');
        Response::redirect('/admin/menu');
    }
}
