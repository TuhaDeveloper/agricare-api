<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReturn extends Model
{
    protected $fillable = [
        'return_number',
        'order_id',
        'type',
        'reason',
        'customer_note',
        'photo_urls_json',
        'status',
        'refund_amount_bdt',
        'replacement_order_id',
        'processed_by',
    ];

    protected function casts(): array
    {
        return [
            'photo_urls_json' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
