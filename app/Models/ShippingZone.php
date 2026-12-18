<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingZone extends Model
{
    protected $fillable = ['name', 'city', 'area', 'fee', 'free_over', 'min_order', 'delivery_time', 'is_active', 'sort_order'];

    protected $casts = ['fee' => 'float', 'free_over' => 'float', 'min_order' => 'float', 'is_active' => 'boolean'];
}
