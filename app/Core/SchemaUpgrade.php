<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use Throwable;

/**
 * Applies the idempotent SQL migrations in database/migrations to a database
 * that was created from an older schema.sql (e.g. production), so pages such
 * as /ai do not crash with "column metadata does not exist".
 *
 * Runs at most once per PHP process; a marker file in the temp dir skips the
 * check on later cold starts of the same container.
 */
final class SchemaUpgrade
{
    private static bool $done = false;

    public static function ensure(PDO $pdo): void
    {
        if (self::$done || Env::getBool('DB_AUTO_MIGRATE', true) === false) {
            return;
        }
        self::$done = true;

        $files = glob(dirname(__DIR__, 2) . '/database/migrations/*.sql') ?: [];
        if ($files === []) {
            return;
        }
        sort($files);

        $marker = sys_get_temp_dir() . '/rma-schema-' . md5(implode('|', array_map(
            static fn (string $f): string => basename($f) . ':' . (string) @filemtime($f) . ':' . (string) @filesize($f),
            $files,
        )));
        if (is_file($marker)) {
            return;
        }

        try {
            if (!self::isOutdated($pdo)) {
                @touch($marker);
                return;
            }

            // Serialize concurrent cold starts; the migrations are idempotent anyway.
            $pdo->exec('SELECT pg_advisory_lock(860117)');
            try {
                if (self::isOutdated($pdo)) {
                    foreach ($files as $file) {
                        $sql = (string) file_get_contents($file);
                        if (trim($sql) !== '') {
                            $pdo->exec($sql);
                            error_log('SchemaUpgrade: applied ' . basename($file));
                        }
                    }
                }
            } finally {
                $pdo->exec('SELECT pg_advisory_unlock(860117)');
            }
            @touch($marker);
        } catch (Throwable $e) {
            error_log('SchemaUpgrade failed: ' . $e->getMessage());
        }
    }

    private static function isOutdated(PDO $pdo): bool
    {
        $hasColumn = (bool) $pdo->query(
            "SELECT 1 FROM information_schema.columns
             WHERE table_schema = current_schema() AND table_name = 'ai_messages' AND column_name = 'metadata'"
        )->fetchColumn();
        if (!$hasColumn) {
            return true;
        }

        $tables = (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = current_schema()
               AND table_name IN ('kb_documents', 'kb_chunks', 'ai_action_requests', 'ai_tool_logs')"
        )->fetchColumn();

        return $tables < 4;
    }
}
