<?php

declare(strict_types=1);

namespace App\Core;

/**
 * PostgreSQL-backed session handler.
 *
 * Vercel/PHP containers are stateless and may run on multiple instances, so
 * PHP's default file sessions are not reliable.  The session id remains a
 * cookie; the serialized session data lives in the `sessions` table.
 */
final class DatabaseSessionHandler implements \SessionHandlerInterface
{
    private static bool $ready = false;

    public function open(string $savePath, string $sessionName): bool
    {
        if (!self::$ready) {
            Database::execute(
                'CREATE TABLE IF NOT EXISTS sessions (
                    id VARCHAR(128) NOT NULL PRIMARY KEY,
                    data TEXT NOT NULL,
                    last_update BIGINT NOT NULL
                )'
            );
            self::$ready = true;
        }

        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $sessionId): string|false
    {
        $row = Database::fetchOne('SELECT data FROM sessions WHERE id = %s', [$sessionId]);

        return $row === null ? '' : (string) $row['data'];
    }

    public function write(string $sessionId, string $data): bool
    {
        $existing = Database::fetchOne('SELECT id FROM sessions WHERE id = %s', [$sessionId]);
        if ($existing === null) {
            Database::execute(
                'INSERT INTO sessions (id, data, last_update) VALUES (%s, %s, %s)',
                [$sessionId, $data, time()],
            );
        } else {
            Database::execute(
                'UPDATE sessions SET data = %s, last_update = %s WHERE id = %s',
                [$data, time(), $sessionId],
            );
        }

        return true;
    }

    public function destroy(string $sessionId): bool
    {
        Database::execute('DELETE FROM sessions WHERE id = %s', [$sessionId]);

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        return Database::execute(
            'DELETE FROM sessions WHERE last_update < %s',
            [time() - $max_lifetime],
        );
    }
}
