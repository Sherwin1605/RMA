<?php

declare(strict_types=1);

namespace App\Core;

/**
 * View renderer with layouts and output buffering.
 */
final class View
{
    public static function render(string $view, array $data = [], string $layout = 'main'): string
    {
        $viewsDir = ROOT . '/app/Views';
        $content = self::capture($viewsDir . '/' . str_replace('.', '/', $view) . '.php', $data);
        $layoutData = $data + ['content' => $content];
        $html = self::capture($viewsDir . '/layouts/' . $layout . '.php', $layoutData);
        // Dữ liệu form cũ chỉ dùng cho đúng một lần hiển thị lại sau lỗi, không lọt sang form khác.
        unset($_SESSION['_old_input']);
        return $html;
    }

    private static function capture(string $file, array $data): string
    {
        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $file);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }
}
