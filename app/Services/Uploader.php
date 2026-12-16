<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;

/**
 * Image upload helper for menu/homepage images.
 */
final class Uploader
{
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function store(array $file, string $folder = 'menu'): string
        {
            if (Env::get('VERCEL') === '1' || Env::get('VERCEL_ENV') !== null) {
                throw new \RuntimeException('Tải lên ảnh không bền trên Vercel. Cấu hình S3/Vercel Blob hoặc chạy local.');
            }
            if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
                throw new \RuntimeException('Không có tệp được tải lên.');
            }
            if (!is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException('Tệp không hợp lệ.');
        }
        $maxBytes = (int) (Env::get('UPLOAD_MAX_MB', '5') ?? 5) * 1024 * 1024;
        if ((int) $file['size'] > $maxBytes) {
            throw new \RuntimeException('Tệp vượt quá ' . (int) (Env::get('UPLOAD_MAX_MB', '5') ?? 5) . ' MB.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file['tmp_name']);
        if (!isset(self::ALLOWED[$mime])) {
            throw new \RuntimeException('Chỉ chấp nhận JPEG, PNG hoặc WebP.');
        }

        $dir = ROOT . '/public/uploads/' . $folder;
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $filename = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . self::ALLOWED[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
            throw new \RuntimeException('Không lưu được tệp.');
        }

        return 'uploads/' . $folder . '/' . $filename;
    }
}
