<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    protected $fillable = [
        'order_id',
        'shipping_method_id',
        'courier_name',
        'tracking_number',
        'delivery_status',
        'dispatched_at',
        'delivered_at',
        'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }
}
