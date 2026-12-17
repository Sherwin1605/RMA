<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use DateTime;
use App\Services\PaymentService;

final class BookingController extends Controller
{
    public function request(): Request
    {
        return new Request();
    }

    public function my(): void
    {
        $user = $this->requireUser();
        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($customer === null) {
            $this->view('booking/my', ['reservations' => []]);
            return;
        }

        $reservations = Database::fetchAll(
            'SELECT r.*, z.name AS zone_name,
                  (SELECT STRING_AGG(t.table_no::text, chr(124) ORDER BY t.table_no)
                                         FROM reservation_tables rt
                                         JOIN tables t ON t.id = rt.table_id
                                         WHERE rt.reservation_id = r.id) AS table_nos
             FROM reservations r
             LEFT JOIN zones z ON z.id = r.zone_id
             WHERE r.customer_id = %s
             ORDER BY r.reservation_date DESC, r.start_time DESC',
            [(int) $customer['id']],
        );

        $this->view('booking/my', ['reservations' => $reservations]);
    }

    public function create(): void
    {
        $this->requireUser();

        $zones = Database::fetchAll('SELECT * FROM zones WHERE is_active = 1 ORDER BY name');
        $tables = Database::fetchAll(
            'SELECT t.*, z.name AS zone_name FROM tables t LEFT JOIN zones z ON z.id = t.zone_id
             WHERE t.is_active = 1 ORDER BY z.name, t.capacity, t.table_no'
        );
        $request = $this->request();
        $prefill = [
            'reservation_type' => (string) ($request->input('type', '') ?? '') === 'party' ? 'party' : '',
            'party_size' => max(0, min(20, (int) ($request->input('party_size', 0) ?? 0))),
            'special_requests' => mb_substr(trim((string) ($request->input('note', '') ?? '')), 0, 200),
        ];
        $this->view('booking/create', [
            'title' => 'Đặt bàn/tiệc',
            'zones' => $zones,
            'tables' => $tables,
            'prefill' => $prefill,
        ]);
    }

    /** JSON: trạng thái trống/bận của từng bàn trong khung giờ, dùng cho form đặt bàn. */
    public function availability(): void
    {
        $this->requireUser(true);
        $request = $this->request();
        $str = static fn (mixed $v): string => is_string($v) ? $v : '';
        $date = $str($request->input('date', ''));
        $start = $this->parseTime($str($request->input('start', '')));
        $end = $this->parseTime($str($request->input('end', '')));
        $parsedDate = \DateTime::createFromFormat('!Y-m-d', $date);
        $validDate = $parsedDate !== false && $parsedDate->format('Y-m-d') === $date;
        if (!$validDate || $start === null || $end === null || $end <= $start) {
            Response::json(['success' => false, 'error' => 'Ngày hoặc giờ không hợp lệ.'], 422);
        }
        $startSql = $start->format('H:i:s');
        $endSql = $end->format('H:i:s');
        $busy = Database::fetchAll(
            'SELECT DISTINCT rt.table_id FROM reservation_tables rt
             JOIN reservations r ON r.id = rt.reservation_id
             WHERE r.reservation_date = %s AND r.status NOT IN (%s, %s)
               AND r.start_time < %s AND r.end_time > %s',
            [$date, 'cancelled', 'no_show', $endSql, $startSql],
        );
        $busyIds = array_map(static fn (array $r): int => (int) $r['table_id'], $busy);
        $tables = [];
        foreach (Database::fetchAll('SELECT id, table_no, capacity, zone_id FROM tables WHERE is_active = 1') as $t) {
            $tables[] = ['id' => (int) $t['id'], 'table_no' => $t['table_no'], 'capacity' => (int) $t['capacity'], 'zone_id' => (int) ($t['zone_id'] ?? 0), 'free' => !in_array((int) $t['id'], $busyIds, true)];
        }
        Response::json(['success' => true, 'date' => $date, 'tables' => $tables]);
    }

    public function store(): void
    {
        $user = $this->requireUser();
        CSRF::verify();

        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($customer === null) {
            Flash::set('error', 'Hồ sơ khách hàng chưa được tạo. Vui lòng cập nhật hồ sơ.');
            Response::redirect('/profile');
        }

        $data = $_POST;
        $validator = new Validator($data, [
            'reservation_date' => 'Ngày đặt',
            'start_time' => 'Giờ bắt đầu',
            'end_time' => 'Giờ kết thúc',
            'party_size' => 'Số khách',
            'reservation_type' => 'Loại đặt',
            'special_requests' => 'Yêu cầu đặc biệt',
        ]);
        $validator->required('reservation_date')->required('start_time')->required('end_time')
            ->required('party_size')->integer('party_size')->date('reservation_date')
            ->in('reservation_type', ['table', 'party']);

        $partySize = (int) ($data['party_size'] ?? 0);
        if ($partySize < 1 || $partySize > 20) {
            $validator->errors['party_size'][] = 'Số khách phải từ 1 đến 20.';
        }

        $start = $this->parseTime((string) ($data['start_time'] ?? ''));
        $end = $this->parseTime((string) ($data['end_time'] ?? ''));
        if ($start === null || $end === null) {
            $validator->errors['start_time'][] = 'Giờ bắt đầu không hợp lệ.';
            $validator->errors['end_time'][] = 'Giờ kết thúc không hợp lệ.';
        } elseif ($end <= $start) {
            $validator->errors['end_time'][] = 'Giờ kết thúc phải sau giờ bắt đầu.';
        }

        $date = (string) ($data['reservation_date'] ?? '');
        if ($date !== '' && strtotime($date) < strtotime(date('Y-m-d'))) {
            $validator->errors['reservation_date'][] = 'Ngày đặt không nằm trong quá khứ.';
        }

        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/bookings/create');
        }

        $zoneId = !empty($data['zone_id']) ? (int) $data['zone_id'] : null;
        $tableIds = array_values(array_filter((array) ($data['table_ids'] ?? []), 'is_numeric'));
        $tableIds = array_map('intval', $tableIds);

        $deposit = $this->depositFor($partySize, (string) ($data['reservation_type'] ?? 'table'));
        $reservationType = (string) ($data['reservation_type'] ?? 'table');
        $startSql = $start?->format('H:i:s') ?? '00:00:00';
        $endSql = $end?->format('H:i:s') ?? '00:00:00';

        try {
            $reservationId = Database::transaction(function () use (
                $customer, $user, $data, $partySize, $reservationType, $zoneId, $tableIds,
                $startSql, $endSql, $deposit
            ) {
                $code = $this->uniqueReservationCode();
                $status = 'pending';

                Database::execute(
                    'INSERT INTO reservations (code, customer_id, staff_id, reservation_type, title, party_size,
                        reservation_date, start_time, end_time, zone_id, special_requests, deposit_amount, deposit_paid, status, created_by)
                     VALUES (%s, %s, NULL, %s, %s, %s, %s, %s, %s, %s, %s, %s, 0, %s, %s)',
                    [
                        $code,
                        $customer['id'],
                        $reservationType,
                        'Đặt bàn/tiệc trực tuyến',
                        $partySize,
                        (string) ($data['reservation_date'] ?? ''),
                        $startSql,
                        $endSql,
                        $zoneId,
                        $data['special_requests'] ?? null,
                        $deposit,
                        $status,
                        $user['id'],
                    ],
                );
                $reservationId = (int) Database::lastId();

                if ($tableIds === []) {
                    $tableIds = $this->autoSelectTables($partySize, (string) ($data['reservation_date'] ?? ''), $startSql, $endSql);
                }

                $assigned = 0;
                foreach ($tableIds as $tableId) {
                    if ($this->tableIsFree($tableId, (string) ($data['reservation_date'] ?? ''), $startSql, $endSql)) {
                        Database::execute('INSERT INTO reservation_tables (reservation_id, table_id) VALUES (%s, %s)', [$reservationId, $tableId]);
                        $assigned++;
                    }
                }
                if ($assigned === 0) {
                    throw new \RuntimeException('Không còn bàn phù hợp cho khung giờ này.');
                }

                if ($deposit > 0) {
                    $invoice = PaymentService::createDepositInvoice($reservationId, $deposit, 'sepay');
                    Database::execute(
                        'INSERT INTO payments (invoice_id, reservation_id, provider, provider_reference, amount, method, status)
                         VALUES (%s, %s, %s, %s, %s, %s, %s)',
                        [$invoice['id'], $reservationId, 'sepay', 'PEND' . date('ymd') . strtoupper(bin2hex(random_bytes(3))), $deposit, 'sepay', 'pending'],
                    );
                }

                Database::execute(
                    'INSERT INTO notifications (user_id, reservation_id, channel, subject, body, status)
                     VALUES (%s, %s, %s, %s, %s, %s)',
                    [$user['id'], $reservationId, 'in_app', 'Yêu cầu đặt bàn/tiệc', 'Hệ thống đã nhận yêu cầu của bạn. Chúng tôi sẽ xác nhận sớm.', 'pending'],
                );

                return $reservationId;
            });
        } catch (\Throwable $e) {
            Logger::warning('Booking failed: ' . $e->getMessage());
            Flash::set('error', 'Không thể tạo đặt bàn: ' . $e->getMessage());
            Response::redirect('/bookings/create');
        }

        Flash::set('success', 'Đã nhận yêu cầu đặt bàn/tiệc. Mã đặt chỗ: ' . $this->reservationCode($reservationId) . '.');
        Response::redirect($deposit > 0 ? '/bookings/' . $reservationId . '/pay' : '/bookings');
    }

    public function cancel(string $id): void
    {
        $user = $this->requireUser();
        CSRF::verify();

        $reservation = Database::fetchOne(
            'SELECT r.*, c.user_id AS user_id FROM reservations r JOIN customers c ON c.id = r.customer_id WHERE r.id = %s',
            [(int) $id],
        );
        if ($reservation === null || (int) $reservation['user_id'] !== (int) $user['id']) {
            Response::abort(404, 'Không tìm thấy đặt bàn/tiệc của bạn.');
        }
        if (!in_array($reservation['status'], ['pending', 'confirmed'], true)) {
            Flash::set('error', 'Chỉ có thể hủy đặt bàn/tiệc ở trạng thái chờ hoặc đã xác nhận.');
            Response::redirect('/bookings');
        }

        Database::transaction(function () use ($reservation, $user): void {
            Database::execute('UPDATE reservations SET status = %s, cancel_reason = %s WHERE id = %s', ['cancelled', 'Khách hủy qua website', (int) $reservation['id']]);
            Database::execute(
                'INSERT INTO notifications (user_id, reservation_id, channel, subject, body, status)
                 VALUES (%s, %s, %s, %s, %s, %s)',
                [(int) $user['id'], (int) $reservation['id'], 'in_app', 'Hủy đặt bàn/tiệc', 'Yêu cầu hủy đã được ghi nhận.', 'sent'],
            );
        });
        $this->audit('reservation.cancel', 'reservations', (int) $reservation['id'], ['status' => $reservation['status']], ['status' => 'cancelled']);
        Flash::set('success', 'Đã hủy đặt bàn/tiệc.');
        Response::redirect('/bookings');
    }

    /** Trang xác nhận và thanh toán đặt cọc (M-07). */
    public function pay(string $id): void
    {
        $user = $this->requireUser();
        $reservation = Database::fetchOne(
            'SELECT r.*, c.user_id AS user_id, z.name AS zone_name,
                    (SELECT STRING_AGG(t.table_no::text, %s ORDER BY t.table_no) FROM reservation_tables rt
                     JOIN tables t ON t.id = rt.table_id WHERE rt.reservation_id = r.id) AS table_nos
             FROM reservations r JOIN customers c ON c.id = r.customer_id LEFT JOIN zones z ON z.id = r.zone_id
             WHERE r.id = %s',
            [', ', (int) $id],
        );
        if ($reservation === null) {
            Response::abort(404, 'Không tìm thấy đặt bàn/tiệc.');
        }
        if ((int) $reservation['user_id'] !== (int) $user['id']) {
            Response::abort(403, 'Bạn không có quyền xem đặt bàn/tiệc này.');
        }

        $deposit = (float) $reservation['deposit_amount'];
        $paid = (float) $reservation['deposit_paid'];
        $isClosed = in_array($reservation['status'], ['cancelled', 'no_show', 'completed'], true);
        $invoice = null;
        if ($deposit > 0) {
            $invoice = PaymentService::invoiceForReservation((int) $reservation['id']);
            if ($invoice === null && !$isClosed && $paid < $deposit) {
                try {
                    $invoice = PaymentService::createDepositInvoice((int) $reservation['id'], $deposit, 'sepay');
                } catch (\Throwable $e) {
                    Logger::warning('Deposit invoice failed: ' . $e->getMessage());
                }
            }
        }
        $outcome = (string) ($this->request()->input('payment', '') ?? '');

        $this->view('booking/pay', [
            'title' => 'Đặt cọc ' . (string) $reservation['code'],
            'reservation' => $reservation,
            'invoice' => $invoice,
            'deposit' => $deposit,
            'paid' => $paid,
            'canPay' => $invoice !== null && !$isClosed && $paid < $deposit,
            'outcome' => in_array($outcome, ['success', 'fail', 'cancel'], true) ? $outcome : '',
        ]);
    }

    private function depositFor(int $partySize, string $type): float
    {
        // Tiệc hoặc từ 6 khách: cọc 40.000 ₫/khách, tối thiểu 200.000 ₫, tối đa 500.000 ₫.
        if ($type === 'party' || $partySize >= 6) {
            return (float) min(500000, max(200000, $partySize * 40000));
        }
        return 0.0;
    }

    private function parseTime(string $value): ?\DateTime
    {
        $value = trim($value);
        if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $value)) {
            return null;
        }
        $time = DateTime::createFromFormat('H:i', $value);
        return $time === false ? null : $time;
    }

    private function uniqueReservationCode(): string
    {
        do {
            $code = 'RB' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
        } while (Database::fetchOne('SELECT id FROM reservations WHERE code = %s', [$code]) !== null);
        return $code;
    }

    private function reservationCode(int $id): string
    {
        $row = Database::fetchOne('SELECT code FROM reservations WHERE id = %s', [$id]);
        return $row['code'] ?? ('RB' . $id);
    }

    private function tableIsFree(int $tableId, string $date, string $start, string $end): bool
    {
        $table = Database::fetchOne('SELECT * FROM tables WHERE id = %s AND is_active = 1', [$tableId]);
        if ($table === null) {
            return false;
        }
        $overlap = Database::fetchOne(
            'SELECT 1 FROM reservation_tables rt
             JOIN reservations r ON r.id = rt.reservation_id
             WHERE rt.table_id = %s AND r.reservation_date = %s
               AND r.status NOT IN (%s, %s)
               AND r.start_time < %s AND r.end_time > %s
             LIMIT 1',
            [$tableId, $date, 'cancelled', 'no_show', $end, $start],
        );
        return $overlap === null;
    }

    private function autoSelectTables(int $partySize, string $date, string $start, string $end): array
    {
        $singleTables = Database::fetchAll('SELECT * FROM tables WHERE is_active = 1 AND capacity >= %s ORDER BY capacity ASC, table_no', [$partySize]);
        foreach ($singleTables as $table) {
            if ($this->tableIsFree((int) $table['id'], $date, $start, $end)) {
                return [(int) $table['id']];
            }
        }
        // Fallback: combine multiple free tables for larger groups
        $allTables = Database::fetchAll('SELECT * FROM tables WHERE is_active = 1 ORDER BY zone_id, capacity DESC, table_no');
        $selected = [];
        $load = 0;
        foreach ($allTables as $table) {
            if ($this->tableIsFree((int) $table['id'], $date, $start, $end)) {
                $selected[] = (int) $table['id'];
                $load += (int) $table['capacity'];
                if ($load >= $partySize) {
                    return $selected;
                }
            }
        }
        return [];
    }
}
