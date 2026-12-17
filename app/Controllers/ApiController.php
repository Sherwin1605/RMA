<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\ApiMenuCache;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Env;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AiService;
use App\Services\PaymentService;
use App\Services\ReportService;
use App\Services\SepayService;

final class ApiController
{
    private static function request(): Request
    {
        return new Request();
    }

    private static function requireUser(): array
    {
        $user = Auth::user();
        if ($user === null) {
            Response::json(['success' => false, 'error' => 'Authentication required.'], 401);
        }
        return $user;
    }

    private static function requirePermission(string $permission): array
    {
        $user = self::requireUser();
        if (!Auth::can($permission)) {
            Response::json(['success' => false, 'error' => 'Forbidden: missing permission ' . $permission], 403);
        }
        return $user;
    }

    private static function verifyCsrf(): void
    {
        if (!CSRF::check(self::request()->header('X-CSRF-Token'))) {
            Response::json(['success' => false, 'error' => 'Invalid or missing CSRF token.'], 419);
        }
    }

    public static function csrf(): void
    {
        Response::json(['success' => true, 'csrf_token' => CSRF::token()]);
    }

    public static function me(): void
    {
        $user = self::requireUser();
        Response::json(['success' => true, 'data' => [
            'id' => (int) $user['id'],
            'email' => $user['email'],
            'full_name' => $user['full_name'],
            'role' => $user['role'],
            'permissions' => $user['permissions'] ?? [],
        ]]);
    }

    public static function register(): void
    {
        self::verifyCsrf();
        $data = self::request()->jsonBody();
        $validator = new Validator($data, ['full_name' => 'Họ và tên', 'email' => 'Email', 'password' => 'Mật khẩu']);
        $validator->required('full_name')->min('full_name', 3)
            ->required('email')->email('email')
            ->required('password')->min('password', 8)->confirmed('password');
        if (!$validator->passes()) {
            Response::json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $email = strtolower(trim((string) $data['email']));
        if (Database::fetchOne('SELECT id FROM users WHERE email = %s', [$email]) !== null) {
            Response::json(['success' => false, 'error' => 'Email already registered.'], 409);
        }
        $roleId = Database::fetchValue('SELECT id FROM roles WHERE name = %s', ['customer']);
        Database::execute(
            'INSERT INTO users (email, phone, password_hash, full_name, role_id, is_active) VALUES (%s, %s, %s, %s, %s, 1)',
            [$email, $data['phone'] ?? null, password_hash((string) $data['password'], PASSWORD_DEFAULT), (string) $data['full_name'], $roleId],
        );
        $userId = (int) Database::lastId();
        Database::execute(
            'INSERT INTO customers (user_id, phone, email) VALUES (%s, %s, %s)',
            [$userId, $data['phone'] ?? null, $email],
        );
        $user = Database::fetchOne(
            'SELECT u.id, u.email, u.full_name, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = %s',
            [$userId],
        );
        Auth::login($user + ['permissions' => []]);
        Response::json(['success' => true, 'data' => $user], 201);
    }

    public static function login(): void
    {
        $data = self::request()->jsonBody();
        $validator = new Validator($data, ['email' => 'Email', 'password' => 'Mật khẩu']);
        $validator->required('email')->email('email')->required('password');
        if (!$validator->passes()) {
            Response::json(['success' => false, 'errors' => $validator->errors()], 422);
        }
        if (!Auth::attempt((string) $data['email'], (string) $data['password'])) {
            Response::json(['success' => false, 'error' => 'Invalid credentials.'], 401);
        }
        $user = Auth::user();
        Response::json(['success' => true, 'data' => [
            'id' => (int) $user['id'],
            'email' => $user['email'],
            'full_name' => $user['full_name'],
            'role' => $user['role'],
            'permissions' => $user['permissions'] ?? [],
        ]]);
    }

    public static function logout(): void
    {
        self::verifyCsrf();
        Auth::logout();
        Response::json(['success' => true]);
    }

    public static function menu(): void
    {
        $q = trim((string) (self::request()->input('q', '') ?? ''));
                $categoryId = (int) (self::request()->input('category', 0) ?? 0);
                $maxPrice = (float) (self::request()->input('max_price', 0) ?? 0);
                $cacheable = $q === ''
                    && $categoryId === 0
                    && $maxPrice <= 0
                    && empty($_COOKIE[session_name()])
                    && empty($_SERVER['HTTP_AUTHORIZATION'])
                    && !str_contains($_SERVER['HTTP_CACHE_CONTROL'] ?? '', 'no-cache');

                if ($cacheable) {
                    $cached = ApiMenuCache::get();
                    if ($cached !== null) {
                        Response::json(['success' => true, 'data' => $cached]);
                    }
                }

                $sql = 'SELECT m.*, c.name AS category_name FROM menu_items m LEFT JOIN menu_categories c ON c.id = m.category_id WHERE m.is_active = 1';
        $params = [];
        if ($q !== '') {
            $sql .= ' AND (m.name LIKE %s OR m.description LIKE %s)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        if ($categoryId > 0) {
            $sql .= ' AND m.category_id = %s';
            $params[] = $categoryId;
        }
        if ($maxPrice > 0) {
            $sql .= ' AND m.price <= %s';
            $params[] = $maxPrice;
        }
        $sql .= ' ORDER BY m.id DESC';
                $data = Database::fetchAll($sql, $params);
                if ($cacheable) {
                    ApiMenuCache::set($data);
                }
                Response::json(['success' => true, 'data' => $data]);
            }

    public static function menuItem(string $id): void
        {
            $item = Database::fetchOne(
                'SELECT m.*, c.name AS category_name FROM menu_items m LEFT JOIN menu_categories c ON c.id = m.category_id WHERE m.id = %s AND m.is_active = 1',
                [(int) $id],
            );
            if ($item === null) {
                Response::json(['success' => false, 'error' => 'Menu item not found.'], 404);
            }
            Response::json(['success' => true, 'data' => $item]);
        }

        public static function combos(): void
        {
            $combos = \App\Models\Combo::all(true);
            $itemsByCombo = \App\Models\Combo::itemsByCombo(array_map(static fn (array $c): int => (int) $c['id'], $combos));
            foreach ($combos as &$combo) {
                $combo['items'] = $itemsByCombo[(int) ($combo['id'] ?? 0)] ?? [];
            }
            unset($combo);

            Response::json(['success' => true, 'data' => $combos]);
        }

        public static function combo(string $id): void
        {
            $combo = Database::fetchOne('SELECT * FROM combos WHERE id = %s AND is_active = 1', [(int) $id]);
            if ($combo === null) {
                Response::json(['success' => false, 'error' => 'Combo not found.'], 404);
            }
            $items = Database::fetchAll(
                'SELECT ci.*,
                        COALESCE(m.name, ci.item_name) AS resolved_name,
                        m.id AS menu_item_id,
                        m.price AS menu_item_price,
                        m.is_active AS menu_is_active
                 FROM combo_items ci
                 LEFT JOIN menu_items m ON m.id = ci.menu_item_id
                 WHERE ci.combo_id = %s
                 ORDER BY ci.sort_order, ci.id',
                [(int) $id],
            );
            $combo['items'] = $items;
            Response::json(['success' => true, 'data' => $combo]);
        }

    public static function bookings(): void
    {
        $user = self::requireUser();
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($customer === null) {
            Response::json(['success' => true, 'data' => []]);
        }
        $rows = Database::fetchAll(
            'SELECT r.*, z.name AS zone_name FROM reservations r LEFT JOIN zones z ON z.id = r.zone_id WHERE r.customer_id = %s ORDER BY r.reservation_date DESC, r.start_time DESC',
            [(int) $customer['id']],
        );
        Response::json(['success' => true, 'data' => $rows]);
    }

    public static function booking(string $id): void
    {
        $user = self::requireUser();
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($customer === null && !Auth::can('booking.view')) {
            Response::json(['success' => false, 'error' => 'Booking not found.'], 404);
        }
        $row = Database::fetchOne(
            'SELECT r.*, z.name AS zone_name FROM reservations r LEFT JOIN zones z ON z.id = r.zone_id
             WHERE r.id = %s' . ($customer !== null ? ' AND r.customer_id = %s' : ''),
            array_values(array_filter([(int) $id, $customer !== null ? (int) $customer['id'] : null], static fn ($v) => $v !== null)),
        );
        if ($row === null) {
            Response::json(['success' => false, 'error' => 'Booking not found.'], 404);
        }
        Response::json(['success' => true, 'data' => $row]);
    }

    public static function cancelBooking(string $id): void
    {
        self::verifyCsrf();
        $user = self::requireUser();
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        $booking = $customer !== null
            ? Database::fetchOne('SELECT * FROM reservations WHERE id = %s AND customer_id = %s', [(int) $id, (int) $customer['id']])
            : null;
        if ($booking === null) {
            Response::json(['success' => false, 'error' => 'Booking not found.'], 404);
        }
        if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
            Response::json(['success' => false, 'error' => 'Booking cannot be cancelled.'], 409);
        }
        Database::execute('UPDATE reservations SET status = %s, cancel_reason = %s WHERE id = %s', ['cancelled', 'Khách hủy qua API', (int) $id]);
        Response::json(['success' => true, 'data' => ['id' => (int) $id, 'status' => 'cancelled']]);
    }

    public static function createBooking(): void
    {
        self::verifyCsrf();
        $user = self::requireUser();
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($customer === null) {
            Response::json(['success' => false, 'error' => 'Customer profile not found.'], 409);
        }
        $data = self::request()->jsonBody();
        $validator = new Validator($data, ['reservation_date' => 'Ngày đặt', 'start_time' => 'Giờ bắt đầu', 'end_time' => 'Giờ kết thúc', 'party_size' => 'Số khách']);
        $validator->required('reservation_date')->required('start_time')->required('end_time')->required('party_size')->integer('party_size');
        $partySize = (int) ($data['party_size'] ?? 0);
        if ($partySize < 1 || $partySize > 20) {
            $validator->errors['party_size'][] = 'Số khách phải từ 1 đến 20.';
        }
        if (!$validator->passes()) {
            Response::json(['success' => false, 'errors' => $validator->errors()], 422);
        }
        $start = self::parseTime((string) ($data['start_time'] ?? ''));
        $end = self::parseTime((string) ($data['end_time'] ?? ''));
        if ($start === null || $end === null || $end <= $start) {
            Response::json(['success' => false, 'error' => 'Invalid time range.'], 422);
        }
        $date = (string) ($data['reservation_date'] ?? '');
        if ($date === '' || strtotime($date) < strtotime(date('Y-m-d'))) {
            Response::json(['success' => false, 'error' => 'Date must be today or later.'], 422);
        }
        $tableIds = array_values(array_filter((array) ($data['table_ids'] ?? []), 'is_numeric'));
        $tableIds = array_map('intval', $tableIds);
        if ($tableIds === []) {
            $tables = Database::fetchAll('SELECT id, capacity FROM tables WHERE is_active = 1 AND capacity >= %s ORDER BY capacity ASC', [$partySize]);
            foreach ($tables as $table) {
                if (self::tableFree((int) $table['id'], $date, $start->format('H:i:s'), $end->format('H:i:s'))) {
                    $tableIds[] = (int) $table['id'];
                    break;
                }
            }
        }
        if ($tableIds === []) {
            Response::json(['success' => false, 'error' => 'No table available for the requested time.'], 409);
            return;
        }
        foreach ($tableIds as $tableId) {
            if (!self::tableFree($tableId, $date, $start->format('H:i:s'), $end->format('H:i:s'))) {
                Response::json(['success' => false, 'error' => 'Table is no longer available.'], 409);
                return;
            }
        }

        $deposit = ($data['reservation_type'] ?? 'table') === 'party' || $partySize >= 6
            ? (float) min(500000, max(200000, $partySize * 40000))
            : 0.0;
        $code = 'RB' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
        while (Database::fetchOne('SELECT id FROM reservations WHERE code = %s', [$code]) !== null) {
            $code = 'RB' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
        }

        $reservationId = Database::transaction(function () use ($customer, $user, $data, $partySize, $date, $start, $end, $tableIds, $deposit, $code): int {
            Database::execute(
                'INSERT INTO reservations (code, customer_id, staff_id, reservation_type, title, party_size, reservation_date, start_time, end_time, zone_id, special_requests, deposit_amount, deposit_paid, status, created_by)
                 VALUES (%s, %s, NULL, %s, %s, %s, %s, %s, %s, %s, %s, %s, 0, %s, %s)',
                [
                    $code,
                    $customer['id'],
                    (string) ($data['reservation_type'] ?? 'table'),
                    'Đặt bàn/tiệc trực tuyến',
                    $partySize,
                    $date,
                    $start->format('H:i:s'),
                    $end->format('H:i:s'),
                    !empty($data['zone_id']) ? (int) $data['zone_id'] : null,
                    $data['special_requests'] ?? null,
                    $deposit,
                    'pending',
                    $user['id'],
                ],
            );
            $reservationId = (int) Database::lastId();
            foreach ($tableIds as $tableId) {
                if (self::tableFree($tableId, $date, $start->format('H:i:s'), $end->format('H:i:s'))) {
                    Database::execute('INSERT INTO reservation_tables (reservation_id, table_id) VALUES (%s, %s)', [$reservationId, $tableId]);
                }
            }
            if ($deposit > 0) {
                $invoice = PaymentService::createDepositInvoice($reservationId, $deposit, 'sepay');
                Database::execute(
                    'INSERT INTO payments (invoice_id, reservation_id, provider, provider_reference, amount, method, status) VALUES (%s, %s, %s, %s, %s, %s, %s)',
                    [$invoice['id'], $reservationId, 'sepay', 'PEND' . date('ymd') . strtoupper(bin2hex(random_bytes(3))), $deposit, 'sepay', 'pending'],
                );
            }
            return $reservationId;
        });

        Response::json(['success' => true, 'data' => ['id' => (int) $reservationId, 'code' => $code]], 201);
    }

    public static function orders(): void
    {
        $user = self::requireUser();
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($customer === null) {
            Response::json(['success' => true, 'data' => []]);
        }
        $rows = Database::fetchAll('SELECT * FROM orders WHERE customer_id = %s ORDER BY created_at DESC LIMIT 100', [(int) $customer['id']]);
        Response::json(['success' => true, 'data' => $rows]);
    }

    public static function order(string $id): void
    {
        $user = self::requireUser();
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        $row = $customer !== null ? Database::fetchOne('SELECT * FROM orders WHERE id = %s AND customer_id = %s', [(int) $id, (int) $customer['id']]) : null;
        if ($row === null) {
            Response::json(['success' => false, 'error' => 'Order not found.'], 404);
        }
        Response::json(['success' => true, 'data' => $row]);
    }

    public static function aiRecommend(): void
    {
        $user = self::requireUser();
        $data = self::request()->jsonBody();
        $result = AiService::recommend($data + ['user_id' => (int) $user['id']]);
        $status = $result['success'] ? 200 : 422;
        Response::json($result, $status);
    }

    public static function aiChat(): void
    {
        $user = Auth::user();
        if ($user !== null) {
            self::verifyCsrf();
        }
        $data = self::request()->jsonBody();
        $result = AiService::chat($data, $user);
        $status = $result['success'] ? 200 : 422;
        Response::json($result, $status);
    }

    public static function aiActionStatus(int $actionId): void
    {
        $user = self::requireUser();
        $allowAdmin = Auth::can('booking.manage') || Auth::can('booking.view');
        $res = AiService::actionStatus($actionId, (int) $user['id'], $allowAdmin);
        if (!$res['success']) {
            Response::json(['success' => false, 'error' => $res['error'] ?? 'Not found.'], (int) ($res['status'] ?: 404));
        }
        Response::json($res, 200);
    }

    public static function aiActionConfirm(int $actionId): void
    {
        self::verifyCsrf();
        $user = self::requireUser();
        $res = AiService::confirmAction($actionId, (int) $user['id']);
        if (!$res['success']) {
            Response::json(['success' => false, 'error' => $res['error'] ?? 'Cannot confirm.'], (int) ($res['status'] ?: 409));
        }
        Response::json($res, 200);
    }

    public static function adminAiKbStatus(): void
    {
        self::requirePermission('menu.manage');
        Response::json(['success' => true, 'data' => AiService::kbStatus()]);
    }

    public static function adminAiKbSync(): void
    {
        self::verifyCsrf();
        self::requirePermission('menu.manage');
        $data = self::request()->jsonBody();
        $res = AiService::syncKb(
            (bool) ($data['use_llm_context'] ?? true),
            (bool) ($data['force_reembed'] ?? false),
        );
        Response::json($res, $res['success'] ? 200 : 500);
    }

    public static function aiStatus(): void
    {
        $data = AiService::status();
        // Kết quả tự nâng cấp schema DB (cột/bảng còn thiếu, lỗi khi chạy migration).
        \App\Core\Database::pdo();
        $data['schema'] = \App\Core\SchemaUpgrade::report();
        // ?probe=1: gọi thử Gemini thật để thấy lỗi (cần đăng nhập để tránh người lạ tiêu quota).
        if ((string) (self::request()->input('probe', '') ?? '') === '1') {
            self::requireUser();
            $data['gemini_probe'] = AiService::probe();
        }
        Response::json(['success' => true, 'data' => $data]);
    }

    public static function aiHistory(): void
    {
        $user = self::requireUser();
        Response::json(['success' => true, 'data' => AiService::history((int) $user['id'], 100)]);
    }

    public static function adminSummary(): void
    {
        self::requirePermission('report.view');
        Response::json(['success' => true, 'data' => ReportService::summary()]);
    }

    public static function adminBookings(): void
    {
        self::requirePermission('booking.view');
        $status = (string) (self::request()->input('status', '') ?? '');
        $sql = 'SELECT r.*, u.full_name AS customer_name, z.name AS zone_name FROM reservations r JOIN customers c ON c.id = r.customer_id JOIN users u ON u.id = c.user_id LEFT JOIN zones z ON z.id = r.zone_id WHERE 1 = 1';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND r.status = %s';
            $params[] = $status;
        }
        $sql .= ' ORDER BY r.reservation_date DESC, r.start_time DESC LIMIT 200';
        Response::json(['success' => true, 'data' => Database::fetchAll($sql, $params)]);
    }

    public static function adminBookingStatus(string $id): void
    {
        self::verifyCsrf();
        self::requirePermission('booking.manage');
        $status = (string) (self::request()->input('status', '') ?? '');
        if (!in_array($status, ['pending', 'confirmed', 'seated', 'served', 'completed', 'cancelled', 'no_show'], true)) {
            Response::json(['success' => false, 'error' => 'Invalid status.'], 422);
        }
        Database::execute('UPDATE reservations SET status = %s WHERE id = %s', [$status, (int) $id]);
        Response::json(['success' => true, 'data' => ['id' => (int) $id, 'status' => $status]]);
    }

    public static function adminOrders(): void
    {
        self::requirePermission('order.view');
        $status = (string) (self::request()->input('status', '') ?? '');
        $sql = 'SELECT o.*, u.full_name AS customer_name FROM orders o JOIN customers c ON c.id = o.customer_id JOIN users u ON u.id = c.user_id WHERE 1 = 1';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND o.status = %s';
            $params[] = $status;
        }
        $sql .= ' ORDER BY o.created_at DESC LIMIT 200';
        Response::json(['success' => true, 'data' => Database::fetchAll($sql, $params)]);
    }

    public static function adminOrderStatus(string $id): void
    {
        self::verifyCsrf();
        self::requirePermission('order.manage');
        $status = (string) (self::request()->input('status', '') ?? '');
        if (!in_array($status, ['pending', 'confirmed', 'preparing', 'served', 'completed', 'cancelled'], true)) {
            Response::json(['success' => false, 'error' => 'Invalid status.'], 422);
        }
        Database::execute('UPDATE orders SET status = %s WHERE id = %s', [$status, (int) $id]);
        Response::json(['success' => true, 'data' => ['id' => (int) $id, 'status' => $status]]);
    }

    public static function adminInventory(): void
    {
        self::requirePermission('inventory.manage');
        Response::json(['success' => true, 'data' => Database::fetchAll(
            'SELECT i.*, s.name AS supplier_name, (i.stock_qty <= i.min_stock) AS is_low FROM ingredients i LEFT JOIN suppliers s ON s.id = i.supplier_id ORDER BY i.name'
        )]);
    }

    public static function adminStockMovement(): void
    {
        self::verifyCsrf();
        self::requirePermission('inventory.manage');
        $data = self::request()->jsonBody();
        $validator = new Validator($data, ['ingredient_id' => 'Nguyên liệu', 'type' => 'Loại', 'quantity' => 'Số lượng']);
        $validator->required('ingredient_id')->numeric('ingredient_id')->required('quantity')->numeric('quantity')->in('type', ['in', 'out', 'adjust']);
        if (!$validator->passes()) {
            Response::json(['success' => false, 'errors' => $validator->errors()], 422);
        }
        $ingredientId = (int) $data['ingredient_id'];
        $quantity = (float) $data['quantity'];
        $type = (string) $data['type'];
        $ingredient = Database::fetchOne('SELECT * FROM ingredients WHERE id = %s', [$ingredientId]);
        if ($ingredient === null || $quantity <= 0) {
            Response::json(['success' => false, 'error' => 'Invalid ingredient or quantity.'], 422);
        }
        Database::execute(
            'INSERT INTO stock_movements (ingredient_id, type, quantity, reference_type, note, user_id) VALUES (%s, %s, %s, %s, %s, %s)',
            [$ingredientId, $type, $quantity, 'manual', $data['note'] ?? 'API', Auth::id()],
        );
        $newStock = (float) $ingredient['stock_qty'];
        if ($type === 'in' || $type === 'adjust') {
            $newStock += $quantity;
        } else {
            $newStock = max(0, $newStock - $quantity);
        }
        Database::execute('UPDATE ingredients SET stock_qty = %s WHERE id = %s', [$newStock, $ingredientId]);
        Response::json(['success' => true, 'data' => ['stock_qty' => $newStock]]);
    }

    public static function adminReports(): void
    {
        self::requirePermission('report.view');
        Response::json(['success' => true, 'data' => ReportService::summary()]);
    }

    public static function checkout(): void
    {
        $user = self::requireUser();
        $invoiceId = (int) (self::request()->input('invoice_id', 0) ?? 0);
        $invoice = Database::fetchOne('SELECT * FROM invoices WHERE id = %s', [$invoiceId]);
        if ($invoice === null) {
            Response::json(['success' => false, 'error' => 'Invoice not found.'], 404);
        }
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($customer === null || (int) $invoice['customer_id'] !== (int) $customer['id']) {
            Response::json(['success' => false, 'error' => 'Forbidden.'], 403);
        }
        try {
            Response::json(['success' => true, 'data' => SepayService::transferQr($invoice)]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public static function paymentStatus(int $invoiceId): void
    {
        $user = self::requireUser();
        $invoice = Database::fetchOne('SELECT i.id, i.status, i.customer_id, i.reservation_id FROM invoices i WHERE i.id = %s', [$invoiceId]);
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($invoice === null || $customer === null || (int) $invoice['customer_id'] !== (int) $customer['id']) {
            Response::json(['success' => false, 'error' => 'Not found.'], 404);
        }
        Response::json(['success' => true, 'data' => ['status' => (string) $invoice['status'], 'paid' => $invoice['status'] === 'paid']]);
    }

    public static function sepayIpn(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            Response::json(['success' => false, 'error' => 'Invalid JSON.'], 400);
            return;
        }
        $req = self::request();
        $signature = $req->header('X-SePay-Signature') ?? $req->header('Signature') ?? null;
        $timestamp = $req->header('X-SePay-Timestamp') ?? null;
        $secretKey = $req->header('X-Secret-Key') ?? null;
        $authorization = $req->header('Authorization') ?? null;
        $result = SepayService::handleIpn($payload, $raw, $signature, $secretKey, $authorization, $timestamp);
        if ($result['success']) {
            // SePay chỉ coi là thành công khi thân phản hồi đúng {"success": true}.
            Response::json(['success' => true], 200);
        }
        Response::json($result, 401);
    }

    private static function parseTime(string $value): ?\DateTime
    {
        if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $value)) {
            return null;
        }
        $time = \DateTime::createFromFormat('H:i', $value);
        return $time === false ? null : $time;
    }

    private static function tableFree(int $tableId, string $date, string $start, string $end): bool
    {
        $overlap = Database::fetchOne(
            'SELECT 1 FROM reservation_tables rt JOIN reservations r ON r.id = rt.reservation_id
             WHERE rt.table_id = %s AND r.reservation_date = %s AND r.status NOT IN (%s, %s)
               AND r.start_time < %s AND r.end_time > %s LIMIT 1',
            [$tableId, $date, 'cancelled', 'no_show', $end, $start],
        );
        return $overlap === null;
    }
}
