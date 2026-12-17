<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;

final class SettingController extends Controller
{
    public function request(): Request
    {
        return new Request();
    }

    public function index(): void
    {
        $this->requirePermission('homepage.manage');
        $contents = Database::fetchAll('SELECT * FROM homepage_contents ORDER BY sort_order, id');
        $this->view('admin/settings/index', ['contents' => $contents]);
    }

    public function update(): void
    {
        $this->requirePermission('homepage.manage');
        CSRF::verify();
        $keys = ['hero', 'booking', 'ai', 'payment'];
        foreach ($keys as $key) {
            $title = trim((string) ($_POST['title_' . $key] ?? ''));
            $content = trim((string) ($_POST['content_' . $key] ?? ''));
            $image = trim((string) ($_POST['image_' . $key] ?? ''));
            $active = isset($_POST['active_' . $key]) ? 1 : 0;
            if ($title === '') {
                continue;
            }
            if ($image !== '') {
                Database::execute(
                    'UPDATE homepage_contents SET title = %s, content = %s, image_path = %s, is_active = %s WHERE key = %s',
                    [$title, $content, $image, $active, $key],
                );
            } else {
                Database::execute(
                    'UPDATE homepage_contents SET title = %s, content = %s, is_active = %s WHERE key = %s',
                    [$title, $content, $active, $key],
                );
            }
        }
        Flash::set('success', 'Đã cập nhật nội dung trang chủ.');
        Response::redirect('/admin/settings');
    }
}
