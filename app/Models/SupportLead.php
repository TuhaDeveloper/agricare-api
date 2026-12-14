<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportLead extends Model
{
    protected $fillable = [
        'plant_scan_id',
        'customer_name',
        'phone',
        'message',
        'consent_given',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'consent_given' => 'boolean',
        ];
    }
}
