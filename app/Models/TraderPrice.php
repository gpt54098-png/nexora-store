<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TraderPrice extends Model
{
    protected $fillable = ['trader_id', 'product_id', 'price', 'carton_price'];

    protected $casts = ['price' => 'float', 'carton_price' => 'float'];
}
