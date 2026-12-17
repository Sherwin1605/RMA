<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * Invoice/payment helpers shared by booking and order flows.
 */
final class PaymentService
{
    public static function invoiceForOrder(int $orderId): ?array
    {
        return Database::fetchOne('SELECT * FROM invoices WHERE order_id = %s ORDER BY id DESC LIMIT 1', [$orderId]);
    }

    public static function invoiceForReservation(int $reservationId): ?array
    {
        return Database::fetchOne('SELECT * FROM invoices WHERE reservation_id = %s ORDER BY id DESC LIMIT 1', [$reservationId]);
    }

    public static function createOrderInvoice(int $orderId, string $method = 'cash'): array
    {
        $order = Database::fetchOne('SELECT * FROM orders WHERE id = %s', [$orderId]);
        if ($order === null) {
            throw new \RuntimeException('Order not found.');
        }
        $existing = self::invoiceForOrder($orderId);
        if ($existing !== null) {
            return $existing;
        }

        $code = 'INV' . date('ym') . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        Database::execute(
            'INSERT INTO invoices (invoice_code, order_id, reservation_id, customer_id, subtotal, discount, tax, total, status, payment_method, notes)
             VALUES (%s, %s, NULL, %s, %s, %s, %s, %s, %s, %s, %s)',
            [
                $code,
                $orderId,
                $order['customer_id'],
                $order['subtotal'],
                $order['discount'],
                $order['tax'],
                $order['total'],
                $order['status'] === 'cancelled' ? 'cancelled' : 'open',
                $method,
                'Hóa đơn đơn hàng',
            ],
        );
        return Database::fetchOne('SELECT * FROM invoices WHERE invoice_code = %s', [$code]);
    }

    public static function createDepositInvoice(int $reservationId, ?float $amount = null, string $method = 'sepay'): array
    {
        $reservation = Database::fetchOne('SELECT * FROM reservations WHERE id = %s', [$reservationId]);
        if ($reservation === null) {
            throw new \RuntimeException('Reservation not found.');
        }
        $existing = self::invoiceForReservation($reservationId);
        if ($existing !== null && (float) $existing['total'] > 0) {
            return $existing;
        }

        $amount ??= (float) $reservation['deposit_amount'];
        if ($amount <= 0) {
            throw new \RuntimeException('Deposit amount must be greater than zero.');
        }
        $code = 'DEP' . date('ym') . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        Database::execute(
            'INSERT INTO invoices (invoice_code, order_id, reservation_id, customer_id, subtotal, discount, tax, total, status, payment_method, notes)
             VALUES (%s, NULL, %s, %s, %s, 0, 0, %s, %s, %s, %s)',
            [$code, $reservationId, $reservation['customer_id'], $amount, $amount, 'open', $method, 'Đặt cọc đặt bàn/tiệc'],
        );
        return Database::fetchOne('SELECT * FROM invoices WHERE invoice_code = %s', [$code]);
    }

    public static function markPaymentPaid(int $paymentId, string $provider, ?string $reference = null, ?string $method = null): array
    {
        $payment = Database::fetchOne('SELECT * FROM payments WHERE id = %s', [$paymentId]);
        if ($payment === null) {
            throw new \RuntimeException('Payment not found.');
        }

        return Database::transaction(static function () use ($payment, $provider, $reference, $method): array {
            Database::execute(
                'UPDATE payments SET status = %s, provider = %s, provider_reference = COALESCE(%s, provider_reference), method = COALESCE(%s, method), paid_at = NOW() WHERE id = %s',
                ['paid', $provider, $reference, $method, $payment['id']],
            );

            if ($payment['invoice_id'] !== null) {
                Database::execute('UPDATE invoices SET status = %s, payment_method = %s WHERE id = %s', ['paid', $provider ?: 'cash', (int) $payment['invoice_id']]);
                $inv = Database::fetchOne('SELECT order_id FROM invoices WHERE id = %s', [(int) $payment['invoice_id']]);
                $orderId = isset($inv['order_id']) && $inv['order_id'] !== null ? (int) $inv['order_id'] : null;
                if ($orderId !== null) {
                    Database::execute('UPDATE orders SET status = %s WHERE id = %s', ['completed', $orderId]);
                    self::decrementStockForOrder($orderId);
                }
            }

            if ($payment['reservation_id'] !== null) {
                $reservation = Database::fetchOne('SELECT deposit_amount, deposit_paid, status FROM reservations WHERE id = %s', [$payment['reservation_id']]);
                if ($reservation !== null) {
                    $newPaid = min((float) $reservation['deposit_amount'], (float) $reservation['deposit_paid'] + (float) $payment['amount']);
                    Database::execute('UPDATE reservations SET deposit_paid = %s WHERE id = %s', [$newPaid, (int) $payment['reservation_id']]);
                    if (in_array($reservation['status'], ['pending', 'confirmed'], true)) {
                        Database::execute('UPDATE reservations SET status = %s WHERE id = %s', ['confirmed', (int) $payment['reservation_id']]);
                    }
                }
            }

            return ['success' => true, 'payment_id' => (int) $payment['id']];
        });
    }

    public static function decrementStockForOrder(int $orderId): int
    {
        $already = Database::fetchOne(
            'SELECT 1 FROM stock_movements WHERE reference_type = %s AND reference_id = %s LIMIT 1',
            ['order', $orderId],
        );
        if ($already !== null) {
            return 0;
        }

        $items = Database::fetchAll(
            'SELECT oi.menu_item_id, oi.quantity, mii.ingredient_id, mii.quantity AS qty_per_portion, i.unit
             FROM order_items oi
             JOIN menu_item_ingredients mii ON mii.menu_item_id = oi.menu_item_id
             JOIN ingredients i ON i.id = mii.ingredient_id
             WHERE oi.order_id = %s',
            [$orderId],
        );

        $moves = [];
        foreach ($items as $item) {
            $needed = round((float) $item['quantity'] * (float) $item['qty_per_portion'], 4);
            if ($needed <= 0) {
                continue;
            }
            $moves[] = [
                (int) $item['ingredient_id'],
                'out',
                $needed,
                null,
                'order',
                $orderId,
                'Xuất kho cho đơn #' . $orderId,
                Auth::id(),
            ];
        }

        if ($moves === []) {
            return 0;
        }

        // Insert rows one by one; this avoids dynamic placeholder groups and keeps errors clear.
        foreach ($moves as $move) {
            Database::execute(
                'INSERT INTO stock_movements (ingredient_id, type, quantity, unit_cost, reference_type, reference_id, note, user_id)
                 VALUES (%s, %s, %s, %s, %s, %s, %s, %s)',
                $move,
            );
            Database::execute(
                'UPDATE ingredients SET stock_qty = GREATEST(0, stock_qty - %s) WHERE id = %s',
                [$move[2], $move[0]],
            );
        }

        return count($moves);
    }
}
