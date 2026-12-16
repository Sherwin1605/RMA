<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

abstract class BaseModel
{
    protected static string $table = '';
    protected static string $primaryKey = 'id';
    protected static array $fillable = [];

    public static function table(): string
    {
        return static::$table;
    }

    public static function find(int|string $id): ?array
    {
        return Database::fetchOne(
                    'SELECT * FROM ' . static::$table . ' WHERE ' . static::$primaryKey . ' = %s LIMIT 1',
                    [$id],
                );
    }

    public static function all(array $where = [], string $orderBy = 'id DESC', int $limit = 0): array
    {
        $sql = 'SELECT * FROM ' . static::$table;
                $params = [];
                if ($where !== []) {
                    $conditions = [];
                    foreach (array_keys($where) as $column) {
                        $conditions[] = $column . ' = %s';
                        $params[] = $where[$column];
                    }
                    $sql .= ' WHERE ' . implode(' AND ', $conditions);
                }
                $sql .= ' ORDER BY ' . $orderBy;
                if ($limit > 0) {
                    $sql .= ' LIMIT %s';
                    $params[] = $limit;
                }
                return Database::fetchAll($sql, $params);
    }

    public static function create(array $data): int
    {
        $data = array_intersect_key($data, array_flip(static::$fillable));
        if ($data === []) {
            throw new \RuntimeException('No fillable values for ' . static::$table . '.');
        }
        $columns = array_keys($data);
        $placeholders = array_fill(0, count($columns), '%s');
        $sql = 'INSERT INTO ' . static::$table . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')';
                Database::execute($sql, array_values($data));
        return (int) Database::lastId();
    }

    public static function update(int|string $id, array $data): bool
    {
        $data = array_intersect_key($data, array_flip(static::$fillable));
        if ($data === []) {
            return false;
        }
        $assignments = [];
        $params = [];
        foreach (array_keys($data) as $column) {
                    $assignments[] = $column . ' = %s';
                    $params[] = $data[$column];
                }
                $params[] = $id;
                $sql = 'UPDATE ' . static::$table . ' SET ' . implode(', ', $assignments) . ' WHERE ' . static::$primaryKey . ' = %s';
                return Database::execute($sql, $params) > 0;
    }

    public static function delete(int|string $id): bool
    {
        return Database::execute(
                    'DELETE FROM ' . static::$table . ' WHERE ' . static::$primaryKey . ' = %s',
                    [$id],
                ) > 0;
    }
}
