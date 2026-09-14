<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Core\PageCache;
use App\Core\SecurityHeaders;

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($requestPath === '/api' || str_starts_with($requestPath, '/api/')) {
    require __DIR__ . '/../api/index.php';
    exit;
}

if (PageCache::isCacheableRequest()) {
    $cached = PageCache::get($requestPath);
    if ($cached !== null) {
            SecurityHeaders::send();
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: public, max-age=0, s-maxage=120, stale-while-revalidate=60');
            header('X-Cache: HIT');
            echo $cached['html'];
            exit;
        }
}

require __DIR__ . '/../app/bootstrap.php';

use App\Core\Request;
use App\Core\Router;

$router = new Router();

$router->dispatch((new Request())->method(), (new Request())->path());
