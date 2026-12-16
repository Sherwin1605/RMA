<?php

declare(strict_types=1);

namespace App\Models;

final class Invoice extends BaseModel
{
    protected static string $table = 'invoices';
    protected static array $fillable = [
        'invoice_code', 'order_id', 'reservation_id', 'customer_id', 'subtotal', 'discount',
        'tax', 'total', 'status', 'payment_method', 'notes',
    ];
}
