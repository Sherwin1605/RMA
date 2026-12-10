<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Short-lived cache for the unfiltered public menu API.
 *
 * The menu is read-heavy for the public landing/menu pages. A 2-second TTL
 * keeps the AI/live-price path fresh while avoiding a DB round-trip for every
 * concurrent load-test request. Authenticated requests and filtered requests
 * never use this cache.
 */
final class ApiMenuCache
{
    private const DIR = '/tmp/restaurant-api-menu-cache';
    private const TTL = 2;

    /** @return array<int, array<string, mixed>>|null */
    public static function get(): ?array
    {
        $file = self::DIR . '/menu.json';
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }

        $entry = json_decode($raw, true);
        if (!is_array($entry) || !isset($entry['data'], $entry['expires'])) {
            @unlink($file);
            return null;
        }
        if ((int) $entry['expires'] < time()) {
            @unlink($file);
            return null;
        }

        return is_array($entry['data']) ? $entry['data'] : null;
    }

    /** @param array<int, array<string, mixed>> $data */
    public static function set(array $data): void
    {
        if (!is_dir(self::DIR) && !mkdir(self::DIR, 0700, true) && !is_dir(self::DIR)) {
            return;
        }

        $payload = json_encode([
            'data' => $data,
            'expires' => time() + self::TTL,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return;
        }

        $file = self::DIR . '/menu.json';
        $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $payload) === false) {
            return;
        }
        @rename($tmp, $file);
    }
}