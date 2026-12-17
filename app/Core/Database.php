<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/**
 * Small PDO wrapper around the shared PostgreSQL 16/17 schema.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $config = self::config();

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            $config['host'],
            $config['port'],
            $config['name'],
        );
        if ($config['sslmode'] !== null && $config['sslmode'] !== '') {
            $dsn .= ';sslmode=' . $config['sslmode'];
        }

        try {
                    $lastError = null;
                    for ($attempt = 0; $attempt < 3; $attempt++) {
                        try {
                            self::$pdo = new PDO($dsn, $config['user'], $config['pass'], [
                                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                                PDO::ATTR_EMULATE_PREPARES => false,
                            ]);
                            SchemaUpgrade::ensure(self::$pdo);
                            return self::$pdo;
                        } catch (PDOException $e) {
                            $lastError = $e;
                            if ($attempt < 2) {
                                usleep((100000 * ($attempt + 1)));
                            }
                        }
                    }
                    throw $lastError ?? new RuntimeException('Database connection failed.');
                } catch (PDOException $e) {
                    error_log('DB connection failed: ' . $e->getMessage());
                    if (Env::getBool('APP_DEBUG', true)) {
                        http_response_code(500);
                        header('Content-Type: text/plain; charset=utf-8');
                        echo 'Database connection failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
                        exit;
                    }
                    http_response_code(500);
                    header('Content-Type: text/plain; charset=utf-8');
                    echo 'Service temporarily unavailable.';
                    exit;
                }

        return self::$pdo;
    }

    /**
     * Accept either the usual DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS variables
     * or a full postgresql:// URL in DATABASE_URL/DB_URL (or DB_HOST itself).
     *
     * @return array{host: string, port: string, name: string, user: string, pass: string, sslmode: ?string}
     */
    private static function config(): array
    {
        $url = Env::get('DATABASE_URL') ?? Env::get('DB_URL');

        if ($url === null || $url === '') {
            $host = Env::get('DB_HOST', '127.0.0.1') ?? '127.0.0.1';
            if (self::isPostgresUrl($host)) {
                $url = $host;
            }
        }

        if ($url !== null && $url !== '') {
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));

            if ($parts === false || !isset($parts['host']) || !in_array($scheme, ['postgres', 'postgresql'], true)) {
                throw new RuntimeException(
                    'DATABASE_URL/DB_URL/DB_HOST must be a postgres:// or postgresql:// URL when a full URL is provided.',
                );
            }

            $sslmode = null;
            if (isset($parts['query'])) {
                parse_str($parts['query'], $query);
                $sslmode = isset($query['sslmode']) ? (string) $query['sslmode'] : null;
            }

            return [
                'host' => (string) $parts['host'],
                'port' => (string) ($parts['port'] ?? Env::get('DB_PORT', '5432') ?? '5432'),
                'name' => ltrim((string) ($parts['path'] ?? ''), '/')
                    ?: (Env::get('DB_NAME', 'restaurant_management_ai') ?? 'restaurant_management_ai'),
                'user' => rawurldecode((string) ($parts['user'] ?? Env::get('DB_USER', 'demo') ?? 'demo')),
                'pass' => rawurldecode((string) ($parts['pass'] ?? Env::get('DB_PASS', 'demo1234') ?? 'demo1234')),
                'sslmode' => $sslmode ?? Env::get('DB_SSLMODE'),
            ];
        }

        return [
            'host' => Env::get('DB_HOST', '127.0.0.1') ?? '127.0.0.1',
            'port' => Env::get('DB_PORT', '5432') ?? '5432',
            'name' => Env::get('DB_NAME', 'restaurant_management_ai') ?? 'restaurant_management_ai',
            'user' => Env::get('DB_USER', 'demo') ?? 'demo',
            'pass' => Env::get('DB_PASS', 'demo1234') ?? 'demo1234',
            'sslmode' => Env::get('DB_SSLMODE'),
        ];
    }

    private static function isPostgresUrl(string $value): bool
    {
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return $scheme === 'postgres' || $scheme === 'postgresql';
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        // The codebase uses %s placeholders for readability; PDO needs ?.
        $sql = str_replace('%s', '?', $sql);
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::query($sql, $params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function fetchValue(string $sql, array $params = [], mixed $default = null): mixed
    {
        $stmt = self::query($sql, $params);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : $value;
    }

    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    public static function lastId(): string
    {
        return (string) self::pdo()->lastInsertId();
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
