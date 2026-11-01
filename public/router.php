<?php

declare(strict_types=1);

// PHP built-in server router: /api/* goes to the JSON API, everything else to the MVC front controller.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_starts_with($path, '/api/') || $path === '/api') {
    require __DIR__ . '/../api/index.php';
    return true;
}

// Static assets must be served by PHP built-in server, not routed to the MVC
// front controller. Without this, /assets/css/*.css, /assets/js/app.js and
// images return 404/HTML and the page appears unstyled.
$staticFile = __DIR__ . $path;
if ($path !== '/' && is_file($staticFile)) {
    return false;
}

require __DIR__ . '/index.php';
return true;
