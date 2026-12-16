<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class AccountController extends Controller
{
    public function request(): Request
    {
        return new Request();
    }

    public function profile(): void
    {
        $user = $this->requireUser();
        $customer = Database::fetchOne('SELECT * FROM customers WHERE user_id = %s', [(int) $user['id']]);
        $reservations = $customer !== null ? Database::fetchAll(
            'SELECT r.*, z.name AS zone_name FROM reservations r LEFT JOIN zones z ON z.id = r.zone_id
             WHERE r.customer_id = %s ORDER BY r.reservation_date DESC, r.start_time DESC',
            [(int) $customer['id']],
        ) : [];
        $orders = $customer !== null ? Database::fetchAll(
            'SELECT * FROM orders WHERE customer_id = %s ORDER BY created_at DESC LIMIT 50',
            [(int) $customer['id']],
        ) : [];

        $this->view('account/profile', [
            'title' => 'Hồ sơ của tôi',
            'user' => $user,
            'customer' => $customer,
            'reservations' => $reservations,
            'orders' => $orders,
        ]);
    }

    public function updateProfile(): void
    {
        $user = $this->requireUser();
        CSRF::verify();
        $data = $_POST;
        $validator = new Validator($data, ['full_name' => 'Họ và tên', 'phone' => 'Số điện thoại']);
        $validator->required('full_name')->min('full_name', 3);
        if (trim((string) ($data['phone'] ?? '')) !== '') {
            $validator->required('phone');
        }
        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/profile');
        }

        $customer = Database::fetchOne('SELECT id FROM customers WHERE user_id = %s', [(int) $user['id']]);
        if ($customer !== null) {
            Database::execute(
                'UPDATE customers SET phone = %s, email = %s, address = %s, note = %s WHERE id = %s',
                [
                    $data['phone'] ?? null,
                    $user['email'],
                    $data['address'] ?? null,
                    $data['note'] ?? null,
                    $customer['id'],
                ],
            );
        }
        Database::execute('UPDATE users SET full_name = %s, phone = %s WHERE id = %s', [
            $data['full_name'],
            $data['phone'] ?? null,
            (int) $user['id'],
        ]);
        $this->audit('user.profile_update', 'users', (int) $user['id'], null, ['full_name' => $data['full_name']]);
        Flash::set('success', 'Hồ sơ đã được cập nhật.');
        Response::redirect('/profile');
    }

    public function updatePassword(): void
    {
        $user = $this->requireUser();
        CSRF::verify();
        $data = $_POST;
        $validator = new Validator($data, ['current_password' => 'Mật khẩu hiện tại', 'password' => 'Mật khẩu mới']);
        $validator->required('current_password')->required('password')->min('password', 8)->confirmed('password');
        if (!$validator->passes()) {
            Flash::keepOld($data);
            $this->errors($validator->errors());
            Response::redirect('/profile');
        }
        if (!password_verify((string) $data['current_password'], (string) $user['password_hash'])) {
            Flash::set('error', 'Mật khẩu hiện tại không đúng.');
            Response::redirect('/profile');
        }
        Database::execute('UPDATE users SET password_hash = %s WHERE id = %s', [
            password_hash((string) $data['password'], PASSWORD_DEFAULT),
            (int) $user['id'],
        ]);
        Flash::set('success', 'Mật khẩu đã được cập nhật.');
        Response::redirect('/profile');
    }
}
