<?php

declare(strict_types=1);

define('ROOT', dirname(__DIR__));

require ROOT . '/vendor/autoload.php';

use App\Core\Env;
use App\Core\PageCache;
use App\Core\SecurityHeaders;

Env::load(ROOT . '/.env');

require ROOT . '/app/Helpers.php';

date_default_timezone_set(Env::get('APP_TIMEZONE', 'Asia/Ho_Chi_Minh') ?? 'Asia/Ho_Chi_Minh');
error_reporting(E_ALL);
ini_set('display_errors', Env::getBool('APP_DEBUG', true) ? '1' : '0');

$isCacheablePublic = PageCache::isCacheableRequest();
$requestPathForSession = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$hasSessionCookie = isset($_COOKIE[session_name()]) && $_COOKIE[session_name()] !== '';
$isSessionlessApi = in_array($requestPathForSession, ['/api/menu', '/api/combos'], true)
    && $requestMethod === 'GET'
    && !$hasSessionCookie
    && empty($_SERVER['HTTP_AUTHORIZATION']);

if ($isCacheablePublic || $isSessionlessApi) {
    // Public pages for anonymous users do not need PHP sessions. Skipping the
    // session handler removes one DB read/write per request and allows the
    // page cache/CDN to serve the HTML without a Set-Cookie header.
    $_SESSION = [];
} elseif (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_save_handler(new \App\Core\DatabaseSessionHandler(), true);
    $https = Env::getBool('APP_HTTPS', false)
        || (($_SERVER['HTTPS'] ?? '') === 'on')
        || str_contains($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '', 'https');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $https,
        'path' => '/',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

header_remove('X-Powered-By');
SecurityHeaders::send();

if ($isCacheablePublic) {
    header('Cache-Control: public, max-age=0, s-maxage=120, stale-while-revalidate=60');
    header('X-Cache: MISS');
} else {
    header('Cache-Control: private, no-store, max-age=0');
}
