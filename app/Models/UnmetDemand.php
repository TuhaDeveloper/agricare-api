<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UnmetDemand extends Model
{
    protected $fillable = [
        'requested_item_name',
        'category_hint',
        'phone',
        'consent_given',
        'occurrence_count',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'consent_given' => 'boolean',
        ];
    }
}
