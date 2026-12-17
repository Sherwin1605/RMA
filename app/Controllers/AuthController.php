<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\CSRF;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\GoogleOAuthService;
use RuntimeException;

final class AuthController extends Controller
{
    public function request(): Request
    {
        return new Request();
    }

    public function login(): void
    {
        if (Auth::check()) {
            Response::redirect('/');
        }
        $this->view('auth/login', ['title' => 'Đăng nhập', 'next' => (string) ($this->request()->input('next', '/') ?? '/')], 'auth');
    }

    public function authenticate(): void
    {
        CSRF::verify();
        $data = $_POST;
        $validator = new Validator($data, ['email' => 'Email', 'password' => 'Mật khẩu']);
        $validator->required('email')->email('email')->required('password');

        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/login' . ($data['next'] ?? '' ? '?next=' . rawurlencode((string) $data['next']) : ''));
        }

        if (!Auth::attempt((string) $data['email'], (string) $data['password'])) {
            Flash::set('error', 'Email hoặc mật khẩu không đúng, hoặc tài khoản đã bị tạm khóa.');
            Response::redirect('/login');
        }

        Response::redirect(self::afterLogin((string) ($data['next'] ?? '/')));
    }

    /** GET /auth/google: send the visitor to Google's consent screen. */
    public function google(): void
    {
        if (Auth::check()) {
            Response::redirect('/');
        }
        if (!GoogleOAuthService::enabled()) {
            Flash::set('error', 'Đăng nhập bằng Google chưa được cấu hình.');
            Response::redirect('/login');
        }
        $next = self::safeNext((string) ($this->request()->input('next', '/') ?? '/'));
        Response::redirect(GoogleOAuthService::authorizationUrl($next));
    }

    /** GET /auth/google/callback: Google redirects back here with ?code&state. */
    public function googleCallback(): void
    {
        if (!GoogleOAuthService::enabled()) {
            Response::redirect('/login');
        }
        try {
            $profile = GoogleOAuthService::handleCallback($_GET);
        } catch (RuntimeException $e) {
            Flash::set('error', $e->getMessage());
            Response::redirect('/login');
        }

        $email = $profile['email'];
        $user = Database::fetchOne('SELECT id, is_active FROM users WHERE email = %s LIMIT 1', [$email]);
        $isNew = false;

        if ($user === null) {
            $name = $profile['name'] !== '' ? $profile['name'] : strstr($email, '@', true);
            $roleId = Database::fetchValue('SELECT id FROM roles WHERE name = %s', ['customer']);
            // Google accounts get a random unusable password: they sign in with Google only.
            Database::execute(
                'INSERT INTO users (email, phone, password_hash, full_name, role_id, is_active, email_verified_at) VALUES (%s, NULL, %s, %s, %s, 1, NOW())',
                [$email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), mb_substr((string) $name, 0, 120), $roleId],
            );
            $userId = (int) Database::lastId();
            Database::execute(
                'INSERT INTO customers (user_id, phone, email, address, note) VALUES (%s, NULL, %s, NULL, %s)',
                [$userId, $email, 'Khách hàng đăng ký bằng Google.'],
            );
            $isNew = true;
        } else {
            if (!(int) $user['is_active']) {
                Flash::set('error', 'Tài khoản của bạn đã bị tạm khóa.');
                Response::redirect('/login');
            }
            $userId = (int) $user['id'];
            Database::execute('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = %s', [$userId]);
        }

        Auth::login(['id' => $userId]);
        Database::execute('UPDATE users SET last_login_at = NOW() WHERE id = %s', [$userId]);
        AuditService::log('auth.login', 'users', $userId, null, ['email' => $email, 'method' => 'google', 'new' => $isNew]);

        if ($isNew) {
            Flash::set('success', 'Đăng ký bằng Google thành công. Chào mừng bạn!');
            Response::redirect('/profile');
        }
        Response::redirect(self::afterLogin($profile['next']));
    }

    private static function safeNext(string $next): string
    {
        if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//') || str_contains($next, '\\')) {
            return '/';
        }
        return $next;
    }

    private static function afterLogin(string $next): string
    {
        $next = self::safeNext($next);
        $role = (string) (Auth::user()['role'] ?? '');
        if ($next === '/' && in_array($role, ['admin', 'manager'], true)) {
            return '/admin';
        }
        return $next;
    }

    public function register(): void
    {
        if (Auth::check()) {
            Response::redirect('/');
        }
        $this->view('auth/register', ['title' => 'Đăng ký'], 'auth');
    }

    public function store(): void
    {
        CSRF::verify();
        $data = $_POST;
        $validator = new Validator($data, [
            'full_name' => 'Họ và tên',
            'email' => 'Email',
            'phone' => 'Số điện thoại',
            'password' => 'Mật khẩu',
        ]);
        $validator->required('full_name')->min('full_name', 3)
            ->required('email')->email('email')
            ->required('password')->min('password', 8)->confirmed('password');

        if ($validator->passes() && trim((string) ($data['phone'] ?? '')) !== '') {
            $phoneValidator = new Validator($data, ['phone' => 'Số điện thoại']);
            $phoneValidator->required('phone');
            if (!$phoneValidator->passes()) {
                $validator->errors = $phoneValidator->errors();
            }
        }

        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/register');
        }

        $email = strtolower(trim((string) $data['email']));
        if (Database::fetchOne('SELECT id FROM users WHERE email = %s', [$email]) !== null) {
            Flash::set('error', 'Email này đã được đăng ký.');
            Response::redirect('/register');
        }
        $phone = trim((string) ($data['phone'] ?? ''));
        if ($phone !== '' && Database::fetchOne('SELECT id FROM users WHERE phone = %s', [$phone]) !== null) {
            Flash::set('error', 'Số điện thoại này đã được sử dụng.');
            Response::redirect('/register');
        }

        $roleId = Database::fetchValue('SELECT id FROM roles WHERE name = %s', ['customer']);
        Database::execute(
            'INSERT INTO users (email, phone, password_hash, full_name, role_id, is_active) VALUES (%s, %s, %s, %s, %s, 1)',
            [$email, $phone !== '' ? $phone : null, password_hash((string) $data['password'], PASSWORD_DEFAULT), (string) $data['full_name'], $roleId],
        );
        $userId = (int) Database::lastId();

        Database::execute(
            'INSERT INTO customers (user_id, phone, email, address, note) VALUES (%s, %s, %s, %s, %s)',
            [$userId, $phone !== '' ? $phone : null, $email, $data['address'] ?? null, 'Khách hàng đăng ký từ website.'],
        );

        Auth::login(['id' => $userId]);
        Flash::set('success', 'Đăng ký thành công. Chào mừng bạn!');
        Response::redirect('/profile');
    }

    public function logout(): void
    {
        CSRF::verify();
        Auth::logout();
        Flash::set('success', 'Bạn đã đăng xuất.');
        Response::redirect('/');
    }
}
