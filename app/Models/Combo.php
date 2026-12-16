<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Combo bàn & tiệc cùng danh sách món (combo_items). */
final class Combo
{
    public const SEGMENTS = ['medium' => 'Tầm trung', 'premium' => 'Cao cấp', 'vip' => 'VIP'];

    public static function all(bool $activeOnly, string $segment = ''): array
    {
        $where = [];
        $params = [];
        if ($activeOnly) {
            $where[] = 'is_active = 1';
        }
        if ($segment !== '' && isset(self::SEGMENTS[$segment])) {
            $where[] = 'segment = %s';
            $params[] = $segment;
        }
        return Database::fetchAll(
            'SELECT * FROM combos' . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY sort_order, id',
            $params,
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM combos WHERE id = %s', [$id]);
    }

    /** Món của một combo (tên lấy theo món hiện tại nếu còn liên kết). */
    public static function itemsFor(int $comboId): array
    {
        return self::itemsByCombo([$comboId])[$comboId] ?? [];
    }

    /** @param int[]|null $comboIds null = mọi combo */
    public static function itemsByCombo(?array $comboIds = null): array
    {
        $sql = 'SELECT ci.*, COALESCE(m.name, ci.item_name) AS resolved_name, m.price AS menu_item_price,
                       m.is_active AS menu_is_active, m.image_path AS menu_image_path
                FROM combo_items ci LEFT JOIN menu_items m ON m.id = ci.menu_item_id';
        $params = [];
        if ($comboIds !== null) {
            if ($comboIds === []) {
                return [];
            }
            $sql .= ' WHERE ci.combo_id IN (' . implode(',', array_fill(0, count($comboIds), '%s')) . ')';
            $params = array_map('intval', $comboIds);
        }
        $grouped = [];
        foreach (Database::fetchAll($sql . ' ORDER BY ci.combo_id, ci.sort_order, ci.id', $params) as $row) {
            $grouped[(int) $row['combo_id']][] = $row;
        }
        return $grouped;
    }

    /**
     * Ghi combo và thay toàn bộ danh sách món trong một transaction.
     * @param array<int, array{menu_item_id:int, quantity:int}> $items
     */
    public static function save(?int $id, array $data, array $items): int
    {
        return (int) Database::transaction(static function () use ($id, $data, $items): int {
            $fields = [$data['code'], $data['name'], $data['segment'], $data['price'], $data['min_people'], $data['max_people'],
                $data['description'], $data['style'], $data['occasion'], $data['image_path'], $data['is_active'], $data['sort_order']];
            if ($id === null) {
                $id = (int) (Database::fetchOne(
                    'INSERT INTO combos (code, name, segment, price, min_people, max_people, description, style, occasion, image_path, is_active, sort_order)
                     VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s) RETURNING id',
                    $fields,
                )['id'] ?? 0);
            } else {
                Database::execute(
                    'UPDATE combos SET code = %s, name = %s, segment = %s, price = %s, min_people = %s, max_people = %s, description = %s,
                            style = %s, occasion = %s, image_path = %s, is_active = %s, sort_order = %s, updated_at = CURRENT_TIMESTAMP
                     WHERE id = %s',
                    [...$fields, $id],
                );
                Database::execute('DELETE FROM combo_items WHERE combo_id = %s', [$id]);
            }
            $names = [];
            $ids = array_column($items, 'menu_item_id');
            if ($ids !== []) {
                foreach (Database::fetchAll('SELECT id, name FROM menu_items WHERE id IN (' . implode(',', array_fill(0, count($ids), '%s')) . ')', $ids) as $row) {
                    $names[(int) $row['id']] = (string) $row['name'];
                }
            }
            foreach (array_values($items) as $i => $item) {
                Database::execute(
                    'INSERT INTO combo_items (combo_id, menu_item_id, item_name, quantity, sort_order) VALUES (%s, %s, %s, %s, %s)',
                    [$id, $item['menu_item_id'], $names[$item['menu_item_id']] ?? 'Món', $item['quantity'], $i + 1],
                );
            }
            return $id;
        });
    }
}
