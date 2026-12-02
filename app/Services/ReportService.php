<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * Aggregate queries used by the dashboard, reports and CSV exports.
 */
final class ReportService
{
    public static function summary(): array
    {
        $today = date('Y-m-d');
        $month = date('Y-m');

        return [
            'revenue_today' => (float) Database::fetchValue(
                'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = %s AND DATE(paid_at) = %s',
                ['paid', $today],
            ),
            'revenue_month' => (float) Database::fetchValue(
                'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = %s AND TO_CHAR(paid_at, %s) = %s',
                                ['paid', 'YYYY-MM', $month],
            ),
            'orders_today' => (int) Database::fetchValue('SELECT COUNT(*) FROM orders WHERE DATE(created_at) = %s', [$today]),
            'reservations_today' => (int) Database::fetchValue('SELECT COUNT(*) FROM reservations WHERE reservation_date = %s', [$today]),
            'pending_bookings' => (int) Database::fetchValue("SELECT COUNT(*) FROM reservations WHERE status = %s", ['pending']),
            'low_stock' => (int) Database::fetchValue('SELECT COUNT(*) FROM ingredients WHERE stock_qty <= min_stock'),
            'menu_items' => (int) Database::fetchValue('SELECT COUNT(*) FROM menu_items WHERE is_active = 1'),
            'ai_messages' => (int) Database::fetchValue('SELECT COUNT(*) FROM ai_messages'),
            'top_menu' => Database::fetchAll(
                'SELECT m.id, m.name, SUM(oi.quantity) AS qty, SUM(oi.total) AS revenue
                 FROM order_items oi
                 JOIN menu_items m ON m.id = oi.menu_item_id
                 GROUP BY m.id, m.name
                 ORDER BY revenue DESC
                 LIMIT 8',
            ),
            'bookings_by_status' => Database::fetchAll(
                'SELECT status, COUNT(*) AS total FROM reservations GROUP BY status ORDER BY total DESC',
            ),
            'revenue_by_month' => self::revenueByMonth(),
        ];
    }

    public static function revenueByMonth(int $months = 6): array
    {
        $rows = Database::fetchAll(
            'SELECT TO_CHAR(paid_at, %s) AS month, COALESCE(SUM(amount), 0) AS revenue
                         FROM payments
                         WHERE status = %s AND paid_at >= CURRENT_DATE - make_interval(months => %s)
                         GROUP BY month
                         ORDER BY month',
                        ['YYYY-MM', 'paid', $months],
        );
        return $rows;
    }

    public static function topMenu(int $limit = 10): array
    {
        return Database::fetchAll(
            'SELECT m.id, m.name, SUM(oi.quantity) AS qty, SUM(oi.total) AS revenue
             FROM order_items oi
             JOIN menu_items m ON m.id = oi.menu_item_id
             GROUP BY m.id, m.name
             ORDER BY revenue DESC
             LIMIT %s',
            [$limit],
        );
    }

    public static function bookingsByStatus(): array
    {
        return Database::fetchAll(
            'SELECT status, COUNT(*) AS total FROM reservations GROUP BY status ORDER BY total DESC',
        );
    }

    public static function inventoryAlerts(): array
    {
        return Database::fetchAll(
            'SELECT id, name, unit, stock_qty, min_stock, expiry_date
             FROM ingredients
             WHERE stock_qty <= min_stock OR (expiry_date IS NOT NULL AND expiry_date <= CURRENT_DATE + 3)
                          ORDER BY stock_qty ASC,
                           (expiry_date IS NOT NULL AND expiry_date <= CURRENT_DATE + 3) DESC,
                           name ASC',
        );
    }

    public static function exportCsv(string $type): void
    {
        $headers = match ($type) {
            'bookings' => ['Mã', 'Khách', 'Ngày', 'Giờ', 'Khách mời', 'Trạng thái', 'Tiền cọc'],
            'orders' => ['Mã', 'Khách', 'Loại', 'Trạng thái', 'Tạm tính', 'Giảm', 'Thuế', 'Tổng'],
            'inventory' => ['Nguyên liệu', 'Đơn vị', 'Tồn kho', 'Tồn kho tối thiểu', 'Ngày hết hạn'],
            default => ['Mã', 'Trạng thái', 'Số lượng'],
        };

        $rows = match ($type) {
            'bookings' => Database::fetchAll(
                'SELECT r.code, u.full_name, r.reservation_date, r.start_time, r.party_size, r.status, r.deposit_amount
                 FROM reservations r JOIN customers c ON c.id = r.customer_id JOIN users u ON u.id = c.user_id
                 ORDER BY r.reservation_date DESC, r.start_time DESC',
            ),
            'orders' => Database::fetchAll(
                'SELECT o.code, u.full_name, o.order_type, o.status, o.subtotal, o.discount, o.tax, o.total
                 FROM orders o JOIN customers c ON c.id = o.customer_id JOIN users u ON u.id = c.user_id
                 ORDER BY o.created_at DESC',
            ),
            'inventory' => Database::fetchAll(
                'SELECT name, unit, stock_qty, min_stock, expiry_date FROM ingredients ORDER BY name',
            ),
            default => [],
        };

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $type . '_' . date('Ymd_His') . '.csv"');
        header('Pragma: no-cache');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_values($row), ',', '"', '');
        }
        fclose($out);
        exit;
    }
}
