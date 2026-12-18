<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMove extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'delta', 'quantity_after', 'reason', 'order_number', 'user_id', 'note'];

    protected $casts = ['delta' => 'float', 'quantity_after' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
