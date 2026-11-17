<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class BookingController extends Controller
{
    public function request(): Request
    {
        return new Request();
    }

    public function index(): void
    {
        $this->requirePermission('booking.view');
        $status = (string) ($this->request()->input('status', '') ?? '');
        $date = (string) ($this->request()->input('date', '') ?? '');

        $sql = 'SELECT r.*, c.user_id, u.full_name AS customer_name, s.employee_code, st.full_name AS staff_name,
                               z.name AS zone_name,
                               (SELECT STRING_AGG(t.table_no::text, chr(124) ORDER BY t.table_no)
                                                       FROM reservation_tables rt JOIN tables t ON t.id = rt.table_id
                                                       WHERE rt.reservation_id = r.id) AS table_nos
                        FROM reservations r
                        JOIN customers c ON c.id = r.customer_id
                        JOIN users u ON u.id = c.user_id
                        LEFT JOIN staff s ON s.id = r.staff_id
                        LEFT JOIN users st ON st.id = s.user_id
                        LEFT JOIN zones z ON z.id = r.zone_id
                        WHERE 1 = 1';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND r.status = %s';
            $params[] = $status;
        }
        if ($date !== '') {
            $sql .= ' AND r.reservation_date = %s';
            $params[] = $date;
        }
        $sql .= ' ORDER BY r.reservation_date DESC, r.start_time DESC';

        $this->view('admin/booking/index', [
            'bookings' => Database::fetchAll($sql, $params),
            'filters' => ['status' => $status, 'date' => $date],
            'statuses' => ['pending', 'confirmed', 'seated', 'served', 'completed', 'cancelled', 'no_show'],
        ]);
    }

    public function show(string $id): void
    {
        $this->requirePermission('booking.view');
        $booking = Database::fetchOne(
            'SELECT r.*, c.user_id, u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
                    s.employee_code, st.full_name AS staff_name, z.name AS zone_name
             FROM reservations r
             JOIN customers c ON c.id = r.customer_id
             JOIN users u ON u.id = c.user_id
             LEFT JOIN staff s ON s.id = r.staff_id
             LEFT JOIN users st ON st.id = s.user_id
             LEFT JOIN zones z ON z.id = r.zone_id
             WHERE r.id = %s',
            [(int) $id],
        );
        if ($booking === null) {
            Response::abort(404, 'Không tìm thấy đặt bàn/tiệc.');
        }

        $tables = Database::fetchAll(
            'SELECT t.* FROM reservation_tables rt JOIN tables t ON t.id = rt.table_id WHERE rt.reservation_id = %s',
            [(int) $id],
        );
        $invoices = Database::fetchAll('SELECT * FROM invoices WHERE reservation_id = %s ORDER BY id DESC', [(int) $id]);
        $payments = Database::fetchAll(
            'SELECT p.*, i.invoice_code FROM payments p LEFT JOIN invoices i ON i.id = p.invoice_id WHERE p.reservation_id = %s ORDER BY p.id DESC',
            [(int) $id],
        );

        $this->view('admin/booking/show', [
            'booking' => $booking,
            'tables' => $tables,
            'invoices' => $invoices,
            'payments' => $payments,
        ]);
    }

    public function updateStatus(string $id): void
    {
        $this->requirePermission('booking.manage');
        CSRF::verify();
        $booking = Database::fetchOne('SELECT * FROM reservations WHERE id = %s', [(int) $id]);
        if ($booking === null) {
            Response::abort(404, 'Không tìm thấy đặt bàn/tiệc.');
        }

        $data = $_POST;
        $validator = new Validator($data, ['status' => 'Trạng thái']);
        $validator->required('status')->in('status', ['pending', 'confirmed', 'seated', 'served', 'completed', 'cancelled', 'no_show']);
        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/admin/bookings/' . $id);
        }

        $status = (string) $data['status'];
        $cancelReason = $status === 'cancelled' ? (string) ($data['cancel_reason'] ?? 'Hủy bởi nhân viên') : null;

        Database::execute(
            'UPDATE reservations SET status = %s, cancel_reason = %s WHERE id = %s',
            [$status, $cancelReason, (int) $id],
        );
        Database::execute(
            'INSERT INTO notifications (user_id, reservation_id, channel, subject, body, status)
             SELECT c.user_id, %s, %s, %s, %s, %s FROM reservations r JOIN customers c ON c.id = r.customer_id WHERE r.id = %s',
            [(int) $id, 'in_app', 'Cập nhật đặt bàn/tiệc', 'Trạng thái đặt bàn/tiệc đã thay đổi.', 'sent', (int) $id],
        );
        $this->audit('booking.status_update', 'reservations', (int) $id, ['status' => $booking['status']], ['status' => $status]);
        Flash::set('success', 'Đã cập nhật trạng thái đặt bàn/tiệc.');
        Response::redirect('/admin/bookings/' . $id);
    }
}
