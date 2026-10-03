<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\AuditService;

/**
 * Session authentication, RBAC and login throttling.
 */
final class Auth
{
    private static ?array $user = null;
    private static ?bool $checked = false;

    public static function user(): ?array
    {
        if (self::$checked && self::$user !== null) {
            return self::$user;
        }
        if (self::$checked && self::$user === null) {
            return null;
        }

        $id = $_SESSION['auth_user_id'] ?? null;
        if (!$id) {
            self::$checked = true;
            self::$user = null;
            return null;
        }

        $user = Database::fetchOne(
            'SELECT u.id, u.role_id, u.email, u.phone, u.password_hash, u.full_name, u.is_active, u.last_login_at,
                    r.name AS role, r.description AS role_description
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = %s',
            [$id],
        );

        if ($user === null || !(int) $user['is_active']) {
            self::logout();
            self::$checked = true;
            self::$user = null;
            return null;
        }

        $user['permissions'] = self::permissionsFor((int) $user['role_id'] ?? 0);
        self::$user = $user;
        self::$checked = true;
        return self::$user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function role(): ?string
    {
        $user = self::user();
        return $user ? (string) $user['role'] : null;
    }

    public static function permissionsFor(int $roleId): array
    {
        $rows = Database::fetchAll(
            'SELECT p.slug
             FROM role_permissions rp
             JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = %s
             ORDER BY p.slug',
            [$roleId],
        );
        return array_map(static fn (array $row): string => (string) $row['slug'], $rows);
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        return in_array($permission, $user['permissions'] ?? [], true);
    }

    public static function attempt(string $email, string $password): bool
    {
        $email = strtolower(trim($email));
        $user = Database::fetchOne(
            'SELECT id, password_hash, is_active FROM users WHERE email = %s LIMIT 1',
            [$email],
        );

        if ($user === null || !(int) $user['is_active']) {
            return false;
        }
        if (!password_verify($password, (string) $user['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['auth_user_id'] = (int) $user['id'];
        $_SESSION['auth_time'] = time();
        $_SESSION['auth_ip'] = $_SERVER['REMOTE_ADDR'] ?? '';

        Database::execute('UPDATE users SET last_login_at = NOW() WHERE id = %s', [(int) $user['id']]);
        AuditService::log('auth.login', 'users', (int) $user['id'], null, ['email' => $email]);
        self::$user = null;
        self::$checked = false;
        return true;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['auth_user_id'] = (int) $user['id'];
        $_SESSION['auth_time'] = time();
        $_SESSION['auth_ip'] = $_SERVER['REMOTE_ADDR'] ?? '';
        self::$user = null;
        self::$checked = false;
    }

    public static function logout(): void
    {
        $id = self::id();
        if ($id !== null) {
            AuditService::log('auth.logout', 'users', $id, null, null);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        self::$user = null;
        self::$checked = false;
    }

    public static function require(bool $json = false): array
    {
        $user = self::user();
        if ($user !== null) {
            return $user;
        }
        if ($json || Request::wantsJson()) {
            Response::json(['success' => false, 'error' => 'Authentication required.'], 401);
        }
        $next = $_SERVER['REQUEST_URI'] ?? '/';
        Response::redirect('/login?next=' . rawurlencode($next));
    }

    public static function requirePermission(string $permission, bool $json = false): array
    {
        $user = self::user();
        if ($user === null) {
            if ($json || Request::wantsJson()) {
                Response::json(['success' => false, 'error' => 'Authentication required.'], 401);
            }
            Response::redirect('/login?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
        }
        if (!self::can($permission)) {
            if ($json || Request::wantsJson()) {
                Response::json(['success' => false, 'error' => 'Forbidden: missing permission ' . $permission], 403);
            }
            Response::abort(403, 'Bạn không có quyền thực hiện thao tác này.');
        }
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }
}
