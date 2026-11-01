<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\AuditService;

abstract class Controller
{
    public function request(): Request
    {
        return new Request();
    }

    protected function view(string $view, array $data = [], string $layout = 'main'): void
    {
        // Trang quản trị luôn dùng layout admin; mục đang mở suy ra từ đường dẫn view (admin/<mục>/...).
        if ($layout === 'main' && str_starts_with($view, 'admin/')) {
            $layout = 'admin';
            $section = explode('/', $view)[1] ?? 'dashboard';
            $aliases = ['booking' => 'bookings', 'order' => 'orders', 'category' => 'categories', 'combo' => 'combos'];
            $data += ['adminActive' => $aliases[$section] ?? $section];
            if ($section === 'staff' && str_ends_with($view, '/shifts')) {
                $data['adminActive'] = 'shifts';
            }
        }
        Response::view($view, $data, $layout);
    }

    protected function json(mixed $data, int $status = 200): void
    {
        Response::json($data, $status);
    }

    protected function requireUser(bool $json = false): array
    {
        return Auth::require($json);
    }

    protected function requirePermission(string $permission, bool $json = false): array
    {
        return Auth::requirePermission($permission, $json);
    }

    protected function redirectWith(string $url, string $message, string $type = 'success'): void
    {
        Flash::set($type, $message);
        Response::redirect($url);
    }

    protected function old(string $key, string $default = ''): string
    {
        $value = Flash::old($key);
        return is_string($value) ? $value : $default;
    }

    protected function errors(array $errors): void
    {
        Flash::set('errors', $errors);
        Flash::keep('errors');
    }

    protected function audit(string $action, string $entityType, ?int $entityId = null, ?array $old = null, ?array $new = null): void
    {
        AuditService::log($action, $entityType, $entityId, $old, $new);
    }

    protected function user(): array
    {
        return Auth::user() ?? [];
    }

    protected function can(string $permission): bool
    {
        return Auth::can($permission);
    }
}
