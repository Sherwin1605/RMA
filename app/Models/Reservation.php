<?php

declare(strict_types=1);

namespace App\Models;

final class Reservation extends BaseModel
{
    protected static string $table = 'reservations';
    protected static array $fillable = [
        'code', 'customer_id', 'staff_id', 'reservation_type', 'title', 'party_size',
        'reservation_date', 'start_time', 'end_time', 'zone_id', 'special_requests',
        'deposit_amount', 'deposit_paid', 'status', 'cancel_reason', 'created_by',
    ];
}
