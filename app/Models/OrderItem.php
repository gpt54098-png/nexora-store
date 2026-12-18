<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'product_id', 'name_snapshot', 'unit_code',
        'quantity_base', 'unit_price_base', 'line_total', 'meta',
    ];

    protected $casts = [
        'quantity_base' => 'float',
        'unit_price_base' => 'float',
        'line_total' => 'float',
        'meta' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
