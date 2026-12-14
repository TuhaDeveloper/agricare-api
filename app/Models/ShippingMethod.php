<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShippingMethod extends Model
{
    protected $fillable = [
        'code',
        'name_bn',
        'base_fee_bdt',
        'free_shipping_min_bdt',
        'estimated_days_text',
        'is_cod_supported',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_cod_supported' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function zones(): HasMany
    {
        return $this->hasMany(DeliveryZone::class);
    }
}
