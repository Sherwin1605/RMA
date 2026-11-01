<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP request wrapper (query, form, JSON body, headers).
 */
final class Request
{
    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function path(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = '/' . trim($path, '/');
        return $path === '' ? '/' : $path;
    }

    public static function isJson(): bool
    {
        return str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
    }

    public function jsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if ($this->isJson()) {
            $body = $this->jsonBody();
            return array_key_exists($key, $body) ? $body[$key] : $default;
        }
        if (array_key_exists($key, $_POST)) {
            return $_POST[$key];
        }
        if (array_key_exists($key, $_GET)) {
            return $_GET[$key];
        }
        return $default;
    }

    public function inputString(string $key, string $default = ''): string
    {
        $value = $this->input($key, $default);
        return is_scalar($value) ? (string) $value : $default;
    }

    public function inputInt(string $key, int $default = 0): int
    {
        $value = $this->input($key, $default);
        return is_scalar($value) ? (int) $value : $default;
    }

    public function inputFloat(string $key, float $default = 0.0): float
    {
        $value = $this->input($key, $default);
        return is_scalar($value) && is_numeric($value) ? (float) $value : $default;
    }

    public function inputBool(string $key, bool $default = false): bool
    {
        $value = $this->input($key, $default);
        if (is_bool($value)) {
            return $value;
        }
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    public function header(string $name): ?string
    {
        $key = strtolower($name);
        $headers = $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $name))] ?? null;
        if ($headers !== null) {
            return (string) $headers;
        }
        $redirect = $_SERVER['REDIRECT_HTTP_' . strtoupper(str_replace('-', '_', $name))] ?? null;
        if ($redirect !== null) {
            return (string) $redirect;
        }
        // Một số môi trường PHP (CGI/FPM, serverless) không đưa Authorization vào $_SERVER.
        if (function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $h => $v) {
                if (strtolower((string) $h) === $key) {
                    return (string) $v;
                }
            }
        }
        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('Authorization');
        if ($auth !== null && preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public function userAgent(): string
    {
        return $_SERVER['HTTP_USER_AGENT'] ?? '';
    }

    public static function wantsJson(): bool
    {
        if (self::isJson()) {
            return true;
        }
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        return str_contains($accept, 'application/json') || str_contains($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '', 'XMLHttpRequest');
    }
}
