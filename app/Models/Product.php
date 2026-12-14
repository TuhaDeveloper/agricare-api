<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'category_id',
        'slug',
        'sku',
        'brand',
        'name_bn',
        'short_description_bn',
        'usage_instructions_bn',
        'details_json',
        'crop_types_json',
        'care_tags_json',
        'price_bdt',
        'original_price_bdt',
        'stock_count',
        'low_stock_threshold',
        'is_perishable',
        'unit_label',
        'rating_avg',
        'review_count',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'details_json' => 'array',
            'crop_types_json' => 'array',
            'care_tags_json' => 'array',
            'is_perishable' => 'boolean',
            'is_active' => 'boolean',
            'rating_avg' => 'float',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('created_at');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class)->where('status', 'approved');
    }
}
