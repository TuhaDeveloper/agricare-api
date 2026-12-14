<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    protected $fillable = [
        'product_id',
        'sku',
        'attribute_type',
        'label_bn',
        'unit_value',
        'unit_code',
        'price_bdt',
        'original_price_bdt',
        'stock_count',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'unit_value' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
