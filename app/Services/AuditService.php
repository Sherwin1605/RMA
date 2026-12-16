<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;

final class AuditService
{
    public static function log(
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $old = null,
        ?array $new = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): void {
        try {
            Database::execute(
                'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_value, new_value, ip, user_agent)
                 VALUES (%s, %s, %s, %s, %s, %s, %s, %s)',
                [
                    Auth::id(),
                    $action,
                    $entityType,
                    $entityId,
                    $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $ip ?? $_SERVER['REMOTE_ADDR'] ?? null,
                    $userAgent ?? substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
                ],
            );
        } catch (\Throwable $e) {
            Logger::error('Audit log failed: ' . $e->getMessage());
        }
    }
}
