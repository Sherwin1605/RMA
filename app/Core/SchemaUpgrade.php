<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use Throwable;

/**
 * Applies the idempotent SQL migrations in database/migrations to a database
 * that was created from an older schema.sql (e.g. production), so pages such
 * as /ai and /admin/ai-approvals do not crash on missing columns or tables.
 *
 * Each statement runs on its own, so one failing optional statement (such as
 * CREATE EXTENSION vector) cannot roll back the others. Runs at most once per
 * PHP process. The result is kept for GET /api/ai/status (field "schema").
 */
final class SchemaUpgrade
{
    private const LOCK_KEY = 860117;

    /** Tables and columns the current code needs. */
    private const REQUIRED_TABLES = ['kb_documents', 'kb_chunks', 'ai_action_requests', 'ai_tool_logs'];

    private static bool $done = false;

    /** @var array<string, mixed> */
    private static array $report = ['ran' => false];

    public static function ensure(PDO $pdo): void
    {
        if (self::$done) {
            return;
        }
        self::$done = true;

        if (Env::getBool('DB_AUTO_MIGRATE', true) === false) {
            self::$report = ['ran' => false, 'disabled' => true];
            return;
        }

        $files = self::migrationFiles();
        try {
            $missing = self::missing($pdo);
            self::$report = ['ran' => false, 'files' => array_map('basename', $files), 'missing' => $missing];
            if ($missing === []) {
                return;
            }
            if ($files === []) {
                self::$report['error'] = 'database/migrations not found in the app image';
                error_log('SchemaUpgrade: missing ' . implode(', ', $missing) . ' but no migration files found');
                return;
            }

            $pdo->query('SELECT pg_advisory_lock(' . self::LOCK_KEY . ')');
            $errors = [];
            $optional = [];
            $applied = 0;
            try {
                foreach ($files as $file) {
                    foreach (self::statements((string) file_get_contents($file)) as $sql) {
                        try {
                            $pdo->exec($sql);
                            $applied++;
                        } catch (Throwable $e) {
                            if (preg_match('/\b(vector|hnsw)\b/i', $sql) === 1) {
                                // pgvector is optional; the backend falls back to JSONB cosine.
                                $optional[] = self::firstLine($sql);
                                continue;
                            }
                            $errors[] = basename($file) . ': ' . self::firstLine($sql) . ' -> ' . $e->getMessage();
                        }
                    }
                }
            } finally {
                $pdo->query('SELECT pg_advisory_unlock(' . self::LOCK_KEY . ')');
            }

            $still = self::missing($pdo);
            self::$report = [
                'ran' => true,
                'files' => array_map('basename', $files),
                'applied_statements' => $applied,
                'missing_before' => $missing,
                'missing' => $still,
                'errors' => array_slice($errors, 0, 10),
                'optional_skipped' => $optional,
            ];
            error_log('SchemaUpgrade: applied ' . $applied . ' statements, still missing: '
                . ($still === [] ? 'none' : implode(', ', $still))
                . ($errors === [] ? '' : '; errors: ' . implode(' | ', $errors)));
        } catch (Throwable $e) {
            self::$report['error'] = $e->getMessage();
            error_log('SchemaUpgrade failed: ' . $e->getMessage());
        }
    }

    /** @return array<string, mixed> */
    public static function report(): array
    {
        return self::$report;
    }

    /** @return list<string> */
    private static function migrationFiles(): array
    {
        $files = glob(dirname(__DIR__, 2) . '/database/migrations/*.sql') ?: [];
        sort($files);

        return array_values($files);
    }

    /**
     * Split a migration into statements. Migrations are written without
     * dollar-quoted bodies, so splitting at semicolons is safe.
     *
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn (string $line): bool => !str_starts_with(ltrim($line), '--'),
        );
        $out = [];
        foreach (explode(';', implode("\n", $lines)) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt !== '') {
                $out[] = $stmt;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function missing(PDO $pdo): array
    {
        $missing = [];
        $hasColumn = (bool) $pdo->query(
            "SELECT 1 FROM information_schema.columns
             WHERE table_schema = current_schema() AND table_name = 'ai_messages' AND column_name = 'metadata'"
        )->fetchColumn();
        if (!$hasColumn) {
            $missing[] = 'ai_messages.metadata';
        }

        $present = $pdo->query(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = current_schema()
               AND table_name IN ('" . implode("','", self::REQUIRED_TABLES) . "')"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach (self::REQUIRED_TABLES as $table) {
            if (!in_array($table, $present, true)) {
                $missing[] = $table;
            }
        }

        return $missing;
    }

    private static function firstLine(string $sql): string
    {
        $line = strtok($sql, "\n");

        return mb_substr($line === false ? $sql : $line, 0, 80);
    }
}
