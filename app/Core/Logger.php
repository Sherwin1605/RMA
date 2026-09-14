<?php

declare(strict_types=1);

namespace App\Core;

/**
 * JSON-lines logger under storage/logs/app.log.
 */
final class Logger
{
    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    private static function write(string $level, string $message, array $context): void
    {
        $dir = ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = json_encode([
                    'ts' => date('c'),
                    'level' => $level,
                    'message' => $message,
                    'context' => $context,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

                if (is_dir($dir) && is_writable($dir)) {
                    @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
                }

                // Vercel/serverless has a read-only or ephemeral filesystem; stderr is
                // collected by the platform log collector.
                error_log($line);
    }
}
