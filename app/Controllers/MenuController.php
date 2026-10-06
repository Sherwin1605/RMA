<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use App\Models\MenuItem;

final class MenuController extends Controller
{
    private const PER_PAGE = 24;

    public function index(): void
    {
        $q = trim((string) ($this->request()->input('q', '') ?? ''));
        $categoryInput = trim((string) ($this->request()->input('category', '0') ?? '0'));
        if ($categoryInput === 'combo') {
            Response::redirect(url('/combos'));
        }
        $categoryId = (int) $categoryInput;
        $maxPrice = (float) ($this->request()->input('max_price', 0) ?? 0);
        $sort = (string) ($this->request()->input('sort', 'featured') ?? 'featured');
        $page = max(1, (int) ($this->request()->input('page', 1) ?? 1));

        $where = ' WHERE m.is_active = 1';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (m.name ILIKE %s OR m.description ILIKE %s)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }
        if ($categoryId > 0) {
            $where .= ' AND m.category_id = %s';
            $params[] = $categoryId;
        }
        if ($maxPrice > 0) {
            $where .= ' AND m.price <= %s';
            $params[] = $maxPrice;
        }
        $orderSql = match ($sort) {
            'price_asc' => 'ORDER BY m.price ASC, m.name ASC',
            'price_desc' => 'ORDER BY m.price DESC, m.name ASC',
            'name' => 'ORDER BY m.name ASC',
            default => 'ORDER BY c.sort_order, m.id',
        };

        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM menu_items m' . $where, $params, 0);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $items = Database::fetchAll(
            'SELECT m.*, c.name AS category_name
             FROM menu_items m
             LEFT JOIN menu_categories c ON c.id = m.category_id' . $where . ' ' . $orderSql
            . ' LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $params
        );

        $categories = Database::fetchAll('SELECT * FROM menu_categories WHERE is_active = 1 ORDER BY sort_order, name');
        $activeCategory = null;
        foreach ($categories as $category) {
            if ((int) $category['id'] === $categoryId) {
                $activeCategory = $category;
            }
        }

        $this->view('menu/index', [
            'title' => $activeCategory !== null ? (string) $activeCategory['name'] : 'Thực đơn',
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'stats' => MenuItem::stats(),
            'categories' => $categories,
            'activeCategory' => $activeCategory,
            'filters' => ['q' => $q, 'category' => $categoryId, 'max_price' => $maxPrice, 'sort' => $sort],
        ]);
    }

    public function show(string $id): void
    {
        $item = Database::fetchOne(
            'SELECT m.*, c.name AS category_name
             FROM menu_items m
             LEFT JOIN menu_categories c ON c.id = m.category_id
             WHERE m.id = %s AND m.is_active = 1',
            [(int) $id],
        );
        if ($item === null) {
            Response::abort(404, 'Món không tồn tại hoặc đã ngừng bán.');
        }

        $ingredients = Database::fetchAll(
            'SELECT i.name, i.unit, mii.quantity
             FROM menu_item_ingredients mii
             JOIN ingredients i ON i.id = mii.ingredient_id
             WHERE mii.menu_item_id = %s
             ORDER BY (CASE WHEN i.unit IN (\'kg\', \'lít\') THEN mii.quantity ELSE 0 END) DESC, i.name',
            [(int) $item['id']],
        );
        $related = Database::fetchAll(
            'SELECT m.id, m.name, m.description, m.price, m.image_path, m.prep_time, c.name AS category_name
             FROM menu_items m
             LEFT JOIN menu_categories c ON c.id = m.category_id
             WHERE m.is_active = 1 AND m.id <> %s AND m.category_id = %s
             ORDER BY (m.image_path IS NULL), abs(m.price - %s), m.id
             LIMIT 4',
            [(int) $item['id'], (int) $item['category_id'], (float) $item['price']],
        );

        $this->view('menu/show', ['title' => (string) $item['name'], 'item' => $item, 'ingredients' => $ingredients, 'related' => $related]);
    }
}
