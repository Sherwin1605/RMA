<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\CSRF;
use App\Core\Env;
use App\Core\Flash;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = Env::get('APP_URL');
        $base = $base !== null ? rtrim($base, '/') : '';

        $isLocalBase = $base === ''
            || preg_match('#^https?://(localhost|127\.0\.0\.1|0\.0\.0\.0)(:\d+)?$#i', $base) === 1;

        if ($isLocalBase) {
            $scheme = 'http';
            if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off') {
                $scheme = 'https';
            }
            if (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
                $forwarded = strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
                if ($forwarded === 'https' || $forwarded === 'http') {
                    $scheme = $forwarded;
                }
            }
            if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
                $scheme = 'https';
            }

            $host = $_SERVER['HTTP_X_FORWARDED_HOST']
                ?? $_SERVER['HTTP_HOST']
                ?? $_SERVER['SERVER_NAME']
                ?? 'localhost';
            $host = trim(explode(',', (string) $host)[0]);

            $base = $scheme . '://' . $host;
        }

        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('format_qty')) {
    /** Số lượng kiểu Việt Nam: bỏ số 0 thừa, dấu phẩy thập phân (12,5 / 0,08 / 3). */
    function format_qty(mixed $value): string
    {
        $n = (float) $value;
        $text = number_format($n, 2, ',', '.');
        return rtrim(rtrim($text, '0'), ',');
    }
}

if (!function_exists('format_portion')) {
    /** Định lượng cho khách đọc: 0,2 kg -> 200 g, 0,05 lít -> 50 ml, còn lại giữ đơn vị. */
    function format_portion(mixed $qty, string $unit): string
    {
        $n = (float) $qty;
        if ($unit === 'kg' && $n < 1) {
            return format_qty($n * 1000) . ' g';
        }
        if ($unit === 'lít' && $n < 1) {
            return format_qty($n * 1000) . ' ml';
        }
        return format_qty($n) . ' ' . $unit;
    }
}

if (!function_exists('format_money')) {
    function format_money(mixed $amount): string
    {
        return number_format((float) $amount, 0, ',', '.') . ' VND';
    }
}

if (!function_exists('format_money_short')) {
    function format_money_short(mixed $amount): string
    {
        $value = (float) $amount;
        if ($value >= 1000000) {
            return number_format($value / 1000000, 1, ',', '.') . 'tr';
        }
        if ($value >= 1000) {
            return number_format($value / 1000, 0, ',', '.') . 'k';
        }
        return number_format($value, 0, ',', '.');
    }
}

if (!function_exists('format_date')) {
    function format_date(mixed $value, string $format = 'd/m/Y'): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $timestamp = is_numeric($value) ? (int) $value : strtotime((string) $value);
        return $timestamp ? date($format, $timestamp) : (string) $value;
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime(mixed $value, string $format = 'd/m/Y H:i'): string
    {
        return format_date($value, $format);
    }
}

if (!function_exists('old')) {
    function old(string $key, string $default = ''): string
    {
        return Flash::old($key, $default);
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return CSRF::field();
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return \App\Core\CSRF::token();
    }
}

if (!function_exists('selected')) {
    function selected(mixed $selected, mixed $current): string
    {
        return ((string) $selected === (string) $current) ? 'selected' : '';
    }
}

if (!function_exists('checked')) {
    function checked(mixed $checked, mixed $current): string
    {
        return ((int) $checked === (int) $current) ? 'checked' : '';
    }
}

if (!function_exists('status_badge')) {
    function status_badge(string $status): string
    {
        // Giữ tên hàm cũ cho các view quản trị; hiển thị theo bộ giao diện mới.
        return status_pill($status);
    }
}

if (!function_exists('status_text')) {
    /** Nhãn tiếng Việt cho mã trạng thái/loại. */
    function status_text(string $status): string
    {
        $labels = [
            'pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'seated' => 'Đã nhận bàn',
            'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy', 'no_show' => 'Không đến',
            'preparing' => 'Đang chuẩn bị', 'served' => 'Đã phục vụ', 'paid' => 'Đã thanh toán',
            'unpaid' => 'Chưa thanh toán', 'failed' => 'Thất bại', 'open' => 'Đang mở',
            'active' => 'Đang bán', 'inactive' => 'Ngừng bán', 'table' => 'Bàn thường', 'party' => 'Tiệc/đoàn',
            'dine_in' => 'Tại bàn', 'takeaway' => 'Mang đi', 'event' => 'Sự kiện', 'sepay' => 'SePay', 'cash' => 'Tiền mặt',
            'transfer' => 'Chuyển khoản', 'manual' => 'Thủ công', 'scheduled' => 'Đã xếp ca', 'worked' => 'Đã làm', 'absent' => 'Vắng',
            'serving' => 'Đang phục vụ', 'refunded' => 'Đã hoàn tiền',
        ];
        return $labels[strtolower($status)] ?? $status;
    }
}

if (!function_exists('status_pill')) {
    /** Huy hiệu trạng thái theo bộ giao diện mới (.badge-status--*). */
    function status_pill(string $status): string
    {
        $key = preg_replace('/[^a-z_]/', '', strtolower($status)) ?: 'info';
        return '<span class="badge-status badge-status--' . $key . '">' . e(status_text($status)) . '</span>';
    }
}

if (!function_exists('field_error')) {
    /** Lỗi kiểm tra dữ liệu của một trường (đọc từ flash, chưa xoá vì layout render sau view). */
    function field_error(string $name): string
    {
        $errors = $_SESSION['_flash']['errors'][$name] ?? null;
        if ($errors === null || $errors === [] || $errors === '') {
            return '';
        }
        $first = is_array($errors) ? (string) reset($errors) : (string) $errors;
        return '<span class="field-error" id="' . e($name) . '-error">' . e($first) . '</span>';
    }
}

if (!function_exists('invalid_attr')) {
    function invalid_attr(string $name): string
    {
        return isset($_SESSION['_flash']['errors'][$name]) ? ' class="is-invalid" aria-invalid="true" aria-describedby="' . e($name) . '-error"' : '';
    }
}

if (!function_exists('truncate')) {
    function truncate(string $text, int $length = 120): string
    {
        return mb_strlen($text) <= $length ? $text : mb_substr($text, 0, $length - 1) . '…';
    }
}

if (!function_exists('current_user_name')) {
    function current_user_name(): string
    {
        $user = Auth::user();
        return $user ? (string) $user['full_name'] : '';
    }
}

if (!function_exists('current_user_role')) {
    function current_user_role(): string
    {
        $user = Auth::user();
        return $user ? (string) $user['role'] : '';
    }
}

if (!function_exists('can')) {
    function can(string $permission): bool
    {
        return Auth::can($permission);
    }
}

if (!function_exists('nl2br_e')) {
    function nl2br_e(?string $text): string
    {
        return nl2br(e((string) $text), false);
    }
}

if (!function_exists('header_categories')) {
    /** Nhóm món đang hiển thị, dùng cho menu đầu trang (một truy vấn mỗi request). */
    function header_categories(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $cache = \App\Core\Database::fetchAll(
                'SELECT id, name FROM menu_categories WHERE is_active = 1 ORDER BY sort_order, name'
            );
        } catch (\Throwable) {
            $cache = [];
        }
        return $cache;
    }
}

if (!function_exists('dish_image')) {
    /**
     * URL ảnh món/combo: dùng image_path nếu tệp tồn tại trong public/ (hoặc là URL tuyệt đối),
     * ngược lại trả ảnh mặc định để không bao giờ hiện ô ảnh vỡ.
     */
    function dish_image(?string $imagePath, string $fallback = 'images/menu/_default.webp'): string
    {
        $imagePath = trim((string) $imagePath);
        if ($imagePath !== '') {
            if (preg_match('#^https?://#i', $imagePath)) {
                return $imagePath;
            }
            $relative = '/' . ltrim($imagePath, '/');
            if (is_file(ROOT . '/public' . $relative)) {
                return url($relative);
            }
        }
        return asset($fallback);
    }
}

if (!function_exists('pending_hitl_count')) {
    /** Số yêu cầu AI đang chờ quản trị viên duyệt (Human-in-the-Loop). */
    function pending_hitl_count(): int
    {
        static $count = null;
        if ($count !== null) {
            return $count;
        }
        try {
            $count = (int) \App\Core\Database::fetchValue(
                "SELECT COUNT(*) FROM ai_action_requests WHERE status = 'awaiting_admin_approval'",
                [],
                0,
            );
        } catch (\Throwable) {
            $count = 0;
        }
        return $count;
    }
}
