<?php

declare(strict_types=1);

namespace App\Models;

final class Order extends BaseModel
{
    protected static string $table = 'orders';
    protected static array $fillable = [
        'code', 'customer_id', 'staff_id', 'reservation_id', 'order_type', 'table_id',
        'status', 'subtotal', 'discount', 'tax', 'total', 'notes',
    ];
}
