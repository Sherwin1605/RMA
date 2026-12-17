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
use App\Services\PaymentService;

final class OrderController extends Controller
{
    public function request(): Request
    {
        return new Request();
    }

    public function index(): void
    {
        $this->requirePermission('order.view');
        $status = (string) ($this->request()->input('status', '') ?? '');
        $type = (string) ($this->request()->input('type', '') ?? '');

        $sql = 'SELECT o.*, u.full_name AS customer_name,
                       (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count,
                       i.invoice_code, i.status AS invoice_status
                FROM orders o
                JOIN customers c ON c.id = o.customer_id
                JOIN users u ON u.id = c.user_id
                LEFT JOIN invoices i ON i.order_id = o.id
                WHERE 1 = 1';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND o.status = %s';
            $params[] = $status;
        }
        if ($type !== '') {
            $sql .= ' AND o.order_type = %s';
            $params[] = $type;
        }
        $sql .= ' ORDER BY o.created_at DESC';

        $this->view('admin/order/index', [
            'orders' => Database::fetchAll($sql, $params),
            'filters' => ['status' => $status, 'type' => $type],
            'statuses' => ['pending', 'confirmed', 'preparing', 'served', 'completed', 'cancelled'],
            'types' => ['dine_in', 'takeaway', 'event'],
        ]);
    }

    public function show(string $id): void
    {
        $this->requirePermission('order.view');
        $order = Database::fetchOne(
            'SELECT o.*, u.full_name AS customer_name, u.phone AS customer_phone, s.employee_code, st.full_name AS staff_name,
                    t.table_no
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             JOIN users u ON u.id = c.user_id
             LEFT JOIN staff s ON s.id = o.staff_id
             LEFT JOIN users st ON st.id = s.user_id
             LEFT JOIN tables t ON t.id = o.table_id
             WHERE o.id = %s',
            [(int) $id],
        );
        if ($order === null) {
            Response::abort(404, 'Không tìm thấy đơn.');
        }

        $items = Database::fetchAll(
            'SELECT oi.*, m.name AS menu_name, m.image_path
             FROM order_items oi
             JOIN menu_items m ON m.id = oi.menu_item_id
             WHERE oi.order_id = %s
             ORDER BY oi.id',
            [(int) $id],
        );
        $invoice = Database::fetchOne('SELECT * FROM invoices WHERE order_id = %s ORDER BY id DESC LIMIT 1', [(int) $id]);
        $payments = Database::fetchAll('SELECT * FROM payments WHERE invoice_id = %s ORDER BY id DESC', [$invoice !== null ? (int) $invoice['id'] : 0]);
        if ($invoice === null && $order['reservation_id'] !== null) {
            $invoice = Database::fetchOne('SELECT * FROM invoices WHERE reservation_id = %s ORDER BY id DESC LIMIT 1', [(int) $order['reservation_id']]);
        }

        $this->view('admin/order/show', [
            'order' => $order,
            'items' => $items,
            'invoice' => $invoice,
            'payments' => $payments,
        ]);
    }

    public function updateStatus(string $id): void
    {
        $this->requirePermission('order.manage');
        CSRF::verify();
        $order = Database::fetchOne('SELECT * FROM orders WHERE id = %s', [(int) $id]);
        if ($order === null) {
            Response::abort(404, 'Không tìm thấy đơn.');
        }

        $data = $_POST;
        $validator = new Validator($data, ['status' => 'Trạng thái']);
        $validator->required('status')->in('status', ['pending', 'confirmed', 'preparing', 'served', 'completed', 'cancelled']);
        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/admin/orders/' . $id);
        }

        $status = (string) $data['status'];
        Database::execute('UPDATE orders SET status = %s WHERE id = %s', [$status, (int) $id]);

        if ($status === 'cancelled') {
            Database::execute('UPDATE invoices SET status = %s WHERE order_id = %s', ['cancelled', (int) $id]);
            Database::execute('UPDATE payments SET status = %s WHERE invoice_id IN (SELECT id FROM invoices WHERE order_id = %s)', ['cancelled', (int) $id]);
        } elseif ($status === 'completed') {
            Database::execute('UPDATE invoices SET status = %s WHERE order_id = %s', ['paid', (int) $id]);
            PaymentService::decrementStockForOrder((int) $id);
        }

        $this->audit('order.status_update', 'orders', (int) $id, ['status' => $order['status']], ['status' => $status]);
        Flash::set('success', 'Đã cập nhật trạng thái đơn.');
        Response::redirect('/admin/orders/' . $id);
    }
}
