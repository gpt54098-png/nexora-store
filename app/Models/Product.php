<?php

namespace App\Models;

use App\Support\Arabic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    protected $fillable = [
        'sku', 'erp_product_id', 'brand', 'weight_grams', 'gallery', 'name', 'name_normalized', 'category_id', 'sale_mode', 'base_unit',
        'retail_price', 'wholesale_price', 'box_quantity', 'box_price', 'carton_quantity', 'carton_price',
        'low_stock_threshold', 'description', 'image_path', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'gallery' => 'array',
        'retail_price' => 'float',
        'wholesale_price' => 'float',
        'box_quantity' => 'float',
        'box_price' => 'float',
        'carton_quantity' => 'float',
        'carton_price' => 'float',
        'low_stock_threshold' => 'float',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            $product->name_normalized = Arabic::normalize($product->name);
            $product->base_unit = $product->sale_mode === 'weight' ? 'gram' : 'piece';
        });

        static::created(function (Product $product) {
            // Every product gets its stock row immediately, at zero. No stock is ever invented.
            $product->stock()->firstOrCreate([], ['quantity' => 0]);
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stock(): HasOne
    {
        return $this->hasOne(Stock::class);
    }

    public function quantity(): float
    {
        return (float) ($this->stock?->quantity ?? 0);
    }
}
