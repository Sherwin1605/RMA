<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use App\Core\Logger;

/**
 * SePay adapter: mã VietQR chuyển khoản + webhook đối soát giao dịch.
 *
 * Credentials are read from the environment only. This class never logs secrets.
 */
final class SepayService
{
    /**
     * Verify and process a SePay IPN webhook. The IPN is idempotent by event id.
     */
    public static function handleIpn(array $payload, ?string $rawBody = null, ?string $signature = null, ?string $secretKey = null, ?string $authorization = null, ?string $timestamp = null): array
    {
        $secret = trim((string) (Env::get('SEPAY_WEBHOOK_SECRET') ?? ''), " \t\n\r\0\x0B\"'");
        $raw = $rawBody ?? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Các kiểu xác thực SePay hỗ trợ:
        // - Webhook biến động số dư, kiểu API Key: "Authorization: Apikey <key>".
        // - Webhook biến động số dư, kiểu HMAC-SHA256: "X-SePay-Signature: sha256=<hex>" + "X-SePay-Timestamp",
        //   ký chuỗi "<timestamp>.<raw body>".
        // - IPN cổng thanh toán, kiểu SECRET_KEY: "X-Secret-Key: <secret>".
        // - Cách cũ: HMAC-SHA256 (hex) của thân request.
        $apiKey = null;
        if ($authorization !== null && preg_match('/^\s*Apikey\s+(.+)$/i', $authorization, $m)) {
            $apiKey = trim($m[1]);
        }
        $error = null;
        if ($secret === '') {
            $error = 'SEPAY_WEBHOOK_SECRET chưa được cấu hình trên máy chủ.';
        } elseif ($apiKey !== null && $apiKey !== '') {
            $error = hash_equals($secret, $apiKey) ? null : 'API key không khớp SEPAY_WEBHOOK_SECRET.';
        } elseif ($secretKey !== null && $secretKey !== '') {
            $error = hash_equals($secret, trim($secretKey)) ? null : 'X-Secret-Key không khớp SEPAY_WEBHOOK_SECRET.';
        } elseif ($signature !== null && $signature !== '') {
            $ok = false;
            if (str_starts_with($signature, 'sha256=') && $timestamp !== null && $timestamp !== '') {
                $ok = hash_equals('sha256=' . hash_hmac('sha256', $timestamp . '.' . $raw, $secret), $signature)
                    && abs(time() - (int) $timestamp) <= 300;
            } else {
                $ok = hash_equals(hash_hmac('sha256', (string) $raw, $secret), $signature);
            }
            $error = $ok ? null : 'Chữ ký HMAC không hợp lệ.';
        } else {
            $error = 'Thiếu header xác thực (Authorization: Apikey …).';
        }
        if ($error !== null) {
            Logger::warning('Sepay IPN rejected: ' . $error, ['keys' => array_keys($payload), 'auth_present' => $authorization !== null]);
            return ['success' => false, 'error' => 'Unauthorized: ' . $error];
        }

        // Định dạng IPN của cổng thanh toán SePay: { notification_type, order{...}, transaction{...} }.
        $order = is_array($payload['order'] ?? null) ? $payload['order'] : [];
        $txn = is_array($payload['transaction'] ?? null) ? $payload['transaction'] : [];
        $notificationType = (string) ($payload['notification_type'] ?? '');
        if ($order !== [] || $txn !== []) {
            $payload['reference'] = $payload['reference'] ?? ($order['order_invoice_number'] ?? null);
            $payload['amount'] = $payload['amount'] ?? ($txn['transaction_amount'] ?? $order['order_amount'] ?? null);
            $payload['transaction_id'] = $payload['transaction_id'] ?? ($txn['transaction_id'] ?? null);
            $payload['status'] = $payload['status'] ?? ($txn['transaction_status'] ?? $order['order_status'] ?? null);
        }

        // Định dạng webhook biến động số dư (chuyển khoản qua mã VietQR): transferType, transferAmount, code, content.
        if (isset($payload['transferAmount']) || isset($payload['transferType'])) {
            if (strtolower((string) ($payload['transferType'] ?? 'in')) !== 'in') {
                return ['success' => true, 'ignored' => 'out'];
            }
            $code = trim((string) ($payload['code'] ?? ''));
            $payload['reference'] = $code !== '' ? $code : self::referenceFromContent((string) ($payload['content'] ?? '') . ' ' . (string) ($payload['description'] ?? ''));
            $payload['amount'] = $payload['transferAmount'] ?? 0;
            $payload['transfer_message'] = (string) ($payload['content'] ?? '');
            $payload['status'] = 'in';
            $payload['transaction_id'] = (string) ($payload['referenceCode'] ?? $payload['id'] ?? '');
            $payload['event_id'] = 'BANK:' . (string) ($payload['id'] ?? '');
        }

        $eventId = (string) ($payload['event_id'] ?? $payload['id'] ?? $payload['transaction_id'] ?? '');
        if ($eventId === '') {
            $eventId = hash('sha256', (string) $raw);
        }
        if ($notificationType !== '') {
            $eventId = $notificationType . ':' . $eventId;
        }
        $existing = Database::fetchOne('SELECT id FROM sepay_webhook_logs WHERE event_id = %s', [$eventId]);
        if ($existing !== null) {
            return ['success' => true, 'duplicate' => true, 'event_id' => $eventId];
        }

        $reference = (string) ($payload['reference'] ?? $payload['code'] ?? $payload['order_invoice_number'] ?? '');
        $amount = (float) ($payload['transfer_amount'] ?? $payload['amount'] ?? 0);
        $transactionId = (string) ($payload['transaction_id'] ?? $payload['id'] ?? '');
        $status = (string) ($payload['status'] ?? $payload['transaction_status'] ?? '');

        Database::execute(
            'INSERT INTO sepay_webhook_logs (event_id, transaction_id, code, amount, content, status, raw, processed_at)
             VALUES (%s, %s, %s, %s, %s, %s, %s, NULL)',
            [$eventId, $transactionId, $reference, $amount, substr((string) ($payload['transfer_message'] ?? ''), 0, 1000), $status, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        );

        if ($notificationType !== '' && $notificationType !== 'ORDER_PAID') {
            // Ví dụ TRANSACTION_VOID: chỉ ghi log, không đánh dấu đã thanh toán.
            Database::execute('UPDATE sepay_webhook_logs SET processed_at = NOW() WHERE event_id = %s', [$eventId]);
            return ['success' => true, 'ignored' => $notificationType, 'event_id' => $eventId];
        }

        // Luồng Agentic AI Harness: mã nội dung AIDEP... khớp yêu cầu đặt bàn từ Trợ lý AI.
        if (str_starts_with(strtoupper(trim($reference)), 'AIDEP')) {
            $harnessRes = AiService::dispatchSepayEvent($reference, $eventId, $amount, $payload);
            Database::execute('UPDATE sepay_webhook_logs SET processed_at = NOW() WHERE event_id = %s', [$eventId]);
            AuditService::log('payment.sepay_ai_harness', 'ai_action_requests', isset($harnessRes['action_id']) ? (int) $harnessRes['action_id'] : null, null, [
                'event_id' => $eventId,
                'reference' => $reference,
                'amount' => $amount,
                'harness' => $harnessRes,
            ]);
            return [
                'success' => true,
                'matched' => (bool) ($harnessRes['matched'] ?? false),
                'event_id' => $eventId,
                'ai_harness' => $harnessRes,
            ];
        }

        $payment = self::findPaymentForReference($reference);
        if ($payment === null) {
            Logger::warning('Sepay IPN for unknown payment', ['reference' => $reference, 'event_id' => $eventId]);
            Database::execute('UPDATE sepay_webhook_logs SET processed_at = NOW() WHERE event_id = %s', [$eventId]);
            return ['success' => true, 'matched' => false, 'event_id' => $eventId];
        }

        $invoiceId = $payment['invoice_id'] !== null ? (int) $payment['invoice_id'] : null;
        $reservationId = $payment['reservation_id'] !== null ? (int) $payment['reservation_id'] : null;
        $isPaidAmount = $amount + 0.001 >= (float) $payment['amount'];

        if (!$isPaidAmount) {
            Database::execute('UPDATE sepay_webhook_logs SET processed_at = NOW() WHERE event_id = %s', [$eventId]);
            return ['success' => true, 'matched' => true, 'amount_ok' => false, 'event_id' => $eventId];
        }

        Database::transaction(static function () use ($payment, $invoiceId, $reservationId, $amount, $eventId, $payload, $status): void {
            Database::execute(
                'UPDATE payments SET status = %s, paid_at = COALESCE(paid_at, NOW()), webhook_payload = %s WHERE id = %s',
                ['paid', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $payment['id']],
            );

            if ($invoiceId !== null) {
                Database::execute(
                    'UPDATE invoices SET status = %s, payment_method = %s WHERE id = %s',
                    ['paid', 'sepay', $invoiceId],
                );

                $orderId = isset($payment['order_id']) && $payment['order_id'] !== null ? (int) $payment['order_id'] : null;
                if ($orderId !== null) {
                    $order = Database::fetchOne('SELECT status FROM orders WHERE id = %s', [$orderId]);
                    if ($order !== null && $order['status'] !== 'cancelled') {
                        Database::execute('UPDATE orders SET status = %s WHERE id = %s', ['completed', $orderId]);
                        PaymentService::decrementStockForOrder($orderId);
                    }
                }
            }

            if ($reservationId !== null) {
                $reservation = Database::fetchOne('SELECT deposit_amount, deposit_paid, status FROM reservations WHERE id = %s', [$reservationId]);
                if ($reservation !== null) {
                    $newPaid = min((float) $reservation['deposit_amount'], (float) $reservation['deposit_paid'] + $amount);
                    Database::execute('UPDATE reservations SET deposit_paid = %s WHERE id = %s', [$newPaid, $reservationId]);
                    if (in_array($reservation['status'], ['pending', 'confirmed'], true)) {
                        Database::execute('UPDATE reservations SET status = %s WHERE id = %s', ['confirmed', $reservationId]);
                    }
                }
            }

            Database::execute('UPDATE sepay_webhook_logs SET processed_at = NOW() WHERE event_id = %s', [$eventId]);
        });

        AuditService::log('payment.sepay_ipn', 'payments', (int) $payment['id'], null, ['event_id' => $eventId, 'amount' => $amount]);

        return ['success' => true, 'matched' => true, 'payment_id' => (int) $payment['id'], 'event_id' => $eventId];
    }

    private static function findPaymentForReference(string $reference): ?array
    {
        $reference = trim($reference);
        if ($reference === '') {
            return null;
        }

        $payment = Database::fetchOne(
            'SELECT p.*, i.invoice_code, i.order_id, i.reservation_id, i.total AS invoice_total
             FROM payments p
             LEFT JOIN invoices i ON i.id = p.invoice_id
             WHERE p.provider_reference = %s
             LIMIT 1',
            [$reference],
        );
        if ($payment !== null) {
            return $payment;
        }

        $payment = Database::fetchOne(
            'SELECT p.*, i.invoice_code, i.order_id, i.reservation_id, i.total AS invoice_total
             FROM payments p
             JOIN invoices i ON i.id = p.invoice_id
             WHERE i.invoice_code = %s AND p.status = %s
             LIMIT 1',
            [$reference, 'pending'],
        );
        if ($payment !== null) {
            return $payment;
        }

        return Database::fetchOne(
            'SELECT p.*, i.invoice_code, i.order_id, i.reservation_id, i.total AS invoice_total
             FROM payments p
             JOIN invoices i ON i.id = p.invoice_id
             WHERE i.reservation_id IN (SELECT id FROM reservations WHERE code = %s) AND p.status = %s
             LIMIT 1',
            [$reference, 'pending'],
        );
    }

    /**
     * Tài khoản nhận chuyển khoản hiển thị trên mã VietQR (có thể đổi bằng biến môi trường).
     */
    public static function bankAccount(): array
    {
        return [
            'bank' => (string) (Env::get('VIETQR_BANK') ?: 'BIDV'),
            'account' => (string) (Env::get('VIETQR_ACCOUNT') ?: '96247RMA'),
            'holder' => (string) (Env::get('VIETQR_HOLDER') ?: 'R&A'),
        ];
    }

    /**
     * Build a VietQR image URL (vietqr.app) for a bank-transfer payment/deposit.
     */
    public static function qrUrl(string $accountNumber, string $bankName, float $amount, string $description, string $holder = ''): string
    {
        $query = [
            'bank' => $bankName,
            'acc' => $accountNumber,
            'template' => 'qronly',
            'showinfo' => 'false',
            'amount' => number_format($amount, 0, '.', ''),
            'des' => $description,
        ];
        if ($holder !== '') {
            $query['holder'] = $holder;
        }
        return 'https://vietqr.app/img?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Chuẩn bị thanh toán chuyển khoản qua mã QR cho một hoá đơn: bảo đảm có dòng payments chờ,
     * trả về ảnh QR + thông tin chuyển khoản. Nội dung chuyển khoản = mã hoá đơn để webhook đối soát.
     */
    public static function transferQr(array $invoice): array
    {
        $invoiceId = (int) $invoice['id'];
        $paid = (float) (Database::fetchOne(
            'SELECT COALESCE(SUM(amount), 0) AS s FROM payments WHERE invoice_id = %s AND status = %s',
            [$invoiceId, 'paid'],
        )['s'] ?? 0);
        $amount = max(0.0, (float) $invoice['total'] - $paid);
        if ($amount <= 0) {
            throw new \RuntimeException('Hoá đơn đã được thanh toán đủ.');
        }

        $pending = Database::fetchOne(
            'SELECT id FROM payments WHERE invoice_id = %s AND status = %s ORDER BY id DESC LIMIT 1',
            [$invoiceId, 'pending'],
        );
        if ($pending === null) {
            Database::execute(
                'INSERT INTO payments (invoice_id, reservation_id, provider, provider_reference, amount, method, status)
                 VALUES (%s, %s, %s, %s, %s, %s, %s)',
                [$invoiceId, $invoice['reservation_id'] ?? null, 'sepay', null, $amount, 'vietqr', 'pending'],
            );
        } else {
            Database::execute('UPDATE payments SET amount = %s WHERE id = %s', [$amount, $pending['id']]);
        }

        $bank = self::bankAccount();
        $content = (string) $invoice['invoice_code'];
        return [
            'mode' => 'qr',
            'qr_url' => self::qrUrl($bank['account'], $bank['bank'], $amount, $content, $bank['holder']),
            'bank' => $bank['bank'],
            'account' => $bank['account'],
            'holder' => $bank['holder'],
            'amount' => $amount,
            'content' => $content,
            'invoice_id' => $invoiceId,
        ];
    }

    /**
     * Tìm mã hoá đơn trong nội dung chuyển khoản (ngân hàng có thể thêm chữ trước/sau, bỏ dấu cách).
     */
    public static function referenceFromContent(string $content): string
    {
        $upper = strtoupper($content);
        // Ưu tiên khớp chính xác định dạng 17 ký tự AIDEP + yymmdd + 6 hex (tránh dính chuỗi mã GD phía sau nếu ngân hàng bỏ dấu cách).
        if (preg_match('/(AIDEP[0-9]{6}[0-9A-F]{6})/', $upper, $m)) {
            return $m[1];
        }
        if (preg_match('/\b((?:AIDEP|DEP|INV)[0-9A-Z]{4,})/', $upper, $m)) {
            return $m[1];
        }
        if (preg_match('/((?:AIDEP|DEP|INV)[0-9A-Z]{4,})/', $upper, $m)) {
            return $m[1];
        }
        return '';
    }
}
