<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Small public-page cache for anonymous GET requests.
 *
 * The app is deployed on serverless PHP where the filesystem is writable in
 * /tmp but not shared between instances. The cache therefore warms per instance;
 * it is intentionally limited to public HTML pages with no session cookie and
 * no query string. Authenticated/private requests never read or write it.
 */
final class PageCache
{
    private const DIR = '/tmp/restaurant-management-cache';
    private const VERSION = '2026-12-17-ai-harness-v2';
    private const TTL = 120;
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** @return array{path: string, html: string, cached_at: int, expires: int}|null */
    public static function get(string $path): ?array
    {
        $file = self::file($path);
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }

        $entry = json_decode($raw, true);
        if (!is_array($entry) || !isset($entry['html'], $entry['expires'])) {
            @unlink($file);
            return null;
        }

        if ((int) $entry['expires'] < time()) {
            @unlink($file);
            return null;
        }

        return [
            'path' => (string) ($entry['path'] ?? $path),
            'html' => (string) $entry['html'],
            'cached_at' => (int) ($entry['cached_at'] ?? time()),
            'expires' => (int) $entry['expires'],
        ];
    }

    public static function store(string $path, string $html): bool
    {
        if (!self::isCacheableRequest() || strlen($html) > self::MAX_BYTES) {
            return false;
        }

        if (!is_dir(self::DIR) && !mkdir(self::DIR, 0700, true) && !is_dir(self::DIR)) {
            return false;
        }

        $entry = [
            'path' => $path,
            'html' => $html,
            'cached_at' => time(),
            'expires' => time() + self::TTL,
        ];
        $payload = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return false;
        }

        $file = self::file($path);
        $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $payload) === false) {
            return false;
        }

        return @rename($tmp, $file);
    }

    public static function isCacheableRequest(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return false;
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (!in_array($path, ['/', '/menu', '/combos'], true)) {
            return false;
        }

        // Query strings are excluded so filters/sorting never receive a stale page.
        $query = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY);
        if (is_string($query) && $query !== '') {
            return false;
        }

        if (isset($_COOKIE[session_name()]) && $_COOKIE[session_name()] !== '') {
            return false;
        }
        if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
            return false;
        }

        return true;
    }

    private static function file(string $path): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        return self::DIR . '/' . hash('sha256', self::VERSION . '|' . $host . '|' . $path) . '.json';
    }
}