<?php

declare(strict_types=1);

namespace App\Models;

final class Payment extends BaseModel
{
    protected static string $table = 'payments';
    protected static array $fillable = [
        'invoice_id', 'reservation_id', 'provider', 'provider_reference', 'amount', 'method',
        'status', 'paid_at', 'webhook_payload',
    ];
}
