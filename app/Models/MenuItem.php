<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class MenuItem extends BaseModel
{
    protected static string $table = 'menu_items';
    protected static array $fillable = ['category_id', 'name', 'description', 'price', 'image_path', 'prep_time', 'is_active'];

    /** Số món, combo và nhóm món đang hiển thị (dùng cho trang chủ và trang thực đơn). */
    public static function stats(): array
    {
        return [
            'items' => (int) Database::fetchValue('SELECT COUNT(*) FROM menu_items WHERE is_active = 1', [], 0),
            'combos' => (int) Database::fetchValue('SELECT COUNT(*) FROM combos WHERE is_active = 1', [], 0),
            'categories' => (int) Database::fetchValue('SELECT COUNT(*) FROM menu_categories WHERE is_active = 1', [], 0),
        ];
    }

    /** Món nổi bật cho trang chủ: ưu tiên danh sách chọn sẵn, bổ sung món có ảnh nếu thiếu. */
    public static function featured(int $limit = 8): array
    {
        $preferred = ['Phở bò tái', 'Bún bò Huế', 'Bánh xèo tôm nhảy', 'Cá lóc nướng trui', 'Gỏi cuốn', 'Cua rang me', 'Bún riêu cua', 'Lẩu hải sản nóng'];
        $placeholders = implode(',', array_fill(0, count($preferred), '%s'));
        $rows = Database::fetchAll(
            "SELECT m.id, m.name, m.description, m.price, m.image_path, m.prep_time, c.name AS category_name
             FROM menu_items m LEFT JOIN menu_categories c ON c.id = m.category_id
             WHERE m.is_active = 1 AND m.name IN ($placeholders)",
            $preferred
        );
        usort($rows, static fn (array $a, array $b): int => array_search($a['name'], $preferred, true) <=> array_search($b['name'], $preferred, true));
        if (count($rows) < $limit) {
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows) ?: [0];
            $more = Database::fetchAll(
                'SELECT m.id, m.name, m.description, m.price, m.image_path, m.prep_time, c.name AS category_name
                 FROM menu_items m LEFT JOIN menu_categories c ON c.id = m.category_id
                 WHERE m.is_active = 1 AND m.id NOT IN (' . implode(',', $ids) . ')
                 ORDER BY (m.image_path IS NULL), m.id LIMIT ' . ($limit - count($rows))
            );
            $rows = array_merge($rows, $more);
        }
        return array_slice($rows, 0, $limit);
    }
}
