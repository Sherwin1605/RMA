<?php

declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    require __DIR__ . '/../app/bootstrap.php';
    define('APP_BOOTSTRAPPED', true);
}

use App\Controllers\ApiController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

$router = new Router();

$router->get('/api/health', static fn (array $params, Request $request) => Response::json([
    'success' => true,
    'data' => [
        'status' => 'ok',
        'app' => 'Restaurant Management & AI',
        'time' => date('c'),
    ],
]));

$router->get('/api/auth/csrf', static fn (array $params, Request $request) => ApiController::csrf());
$router->post('/api/auth/register', static fn (array $params, Request $request) => ApiController::register());
$router->post('/api/auth/login', static fn (array $params, Request $request) => ApiController::login());
$router->post('/api/auth/logout', static fn (array $params, Request $request) => ApiController::logout());
$router->get('/api/auth/me', static fn (array $params, Request $request) => ApiController::me());

$router->get('/api/menu', static fn (array $params, Request $request) => ApiController::menu());
$router->get('/api/menu/{id}', static fn (array $params, Request $request) => ApiController::menuItem($params['id']));
$router->get('/api/combos', static fn (array $params, Request $request) => ApiController::combos());
$router->get('/api/combos/{id}', static fn (array $params, Request $request) => ApiController::combo($params['id']));

$router->get('/api/bookings', static fn (array $params, Request $request) => ApiController::bookings());
$router->post('/api/bookings', static fn (array $params, Request $request) => ApiController::createBooking());
$router->get('/api/bookings/{id}', static fn (array $params, Request $request) => ApiController::booking($params['id']));
$router->post('/api/bookings/{id}/cancel', static fn (array $params, Request $request) => ApiController::cancelBooking($params['id']));

$router->get('/api/orders', static fn (array $params, Request $request) => ApiController::orders());
$router->get('/api/orders/{id}', static fn (array $params, Request $request) => ApiController::order($params['id']));

$router->post('/api/ai/recommend', static fn (array $params, Request $request) => ApiController::aiRecommend());
$router->post('/api/ai/chat', static fn (array $params, Request $request) => ApiController::aiChat());
$router->get('/api/ai/status', static fn (array $params, Request $request) => ApiController::aiStatus());
$router->get('/api/ai/history', static fn (array $params, Request $request) => ApiController::aiHistory());
$router->get('/api/ai/actions/{id}/status', static fn (array $params, Request $request) => ApiController::aiActionStatus((int) $params['id']));
$router->post('/api/ai/actions/{id}/confirm', static fn (array $params, Request $request) => ApiController::aiActionConfirm((int) $params['id']));

$router->get('/api/admin/summary', static fn (array $params, Request $request) => ApiController::adminSummary());
$router->get('/api/admin/bookings', static fn (array $params, Request $request) => ApiController::adminBookings());
$router->post('/api/admin/bookings/{id}/status', static fn (array $params, Request $request) => ApiController::adminBookingStatus($params['id']));
$router->get('/api/admin/orders', static fn (array $params, Request $request) => ApiController::adminOrders());
$router->post('/api/admin/orders/{id}/status', static fn (array $params, Request $request) => ApiController::adminOrderStatus($params['id']));
$router->get('/api/admin/inventory', static fn (array $params, Request $request) => ApiController::adminInventory());
$router->post('/api/admin/inventory/movements', static fn (array $params, Request $request) => ApiController::adminStockMovement());
$router->get('/api/admin/reports', static fn (array $params, Request $request) => ApiController::adminReports());
$router->get('/api/admin/ai/kb/status', static fn (array $params, Request $request) => ApiController::adminAiKbStatus());
$router->post('/api/admin/ai/kb/sync', static fn (array $params, Request $request) => ApiController::adminAiKbSync());

$router->post('/api/payments/checkout', static fn (array $params, Request $request) => ApiController::checkout());
$router->get('/api/payments/{id}/status', static fn (array $params, Request $request) => ApiController::paymentStatus((int) $params['id']));
$router->post('/api/payments/sepay/ipn', static fn (array $params, Request $request) => ApiController::sepayIpn());

$router->dispatch((new Request())->method(), (new Request())->path());
