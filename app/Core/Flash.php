<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session flash messages and old input.
 */
final class Flash
{
    public static function set(string $type, string|array $message): void
    {
        $_SESSION['_flash'][$type] = $message;
    }

    public static function get(string $type = 'success'): string|array|null
    {
        $message = $_SESSION['_flash'][$type] ?? null;
        unset($_SESSION['_flash'][$type]);
        return $message;
    }

    public static function all(): array
    {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $messages;
    }

    public static function old(string $key, string $default = ''): string
    {
        $value = $_SESSION['_old_input'][$key] ?? $default;
        return is_scalar($value) ? (string) $value : $default;
    }

    public static function keepOld(array $data): void
    {
        $_SESSION['_old_input'] = [];
        foreach ($data as $key => $value) {
            if (is_scalar($value)) {
                $_SESSION['_old_input'][$key] = (string) $value;
            }
        }
    }

    public static function keep(string $key): void
    {
        // Flash::get() removes the key; keep() is used by views that need old input.
        if (isset($_SESSION['_flash'][$key])) {
            $_SESSION['_old_input'][$key] = $_SESSION['_flash'][$key];
        }
    }
}
