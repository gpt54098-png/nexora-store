<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const STATUSES = ['new', 'accepted', 'preparing', 'out_for_delivery', 'delivered', 'cancelled'];

    public const LABELS = [
        'new' => 'جديد',
        'accepted' => 'مقبول',
        'preparing' => 'قيد التجهيز',
        'out_for_delivery' => 'خرج للتوصيل',
        'delivered' => 'تم التسليم',
        'cancelled' => 'ملغي',
    ];

    /** The only status moves the dashboard allows. */
    public const FLOW = [
        'new' => ['accepted', 'cancelled'],
        'accepted' => ['preparing', 'cancelled'],
        'preparing' => ['out_for_delivery', 'cancelled'],
        'out_for_delivery' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    protected $fillable = [
        'number', 'channel', 'status', 'trader_id', 'customer_name', 'phone', 'address',
        'shipping_zone_id', 'subtotal', 'shipping_fee', 'discount', 'total',
        'payment_method', 'notes', 'stock_returned_at', 'cancelled_at', 'cancel_reason',
    ];

    protected $casts = [
        'subtotal' => 'float',
        'shipping_fee' => 'float',
        'discount' => 'float',
        'total' => 'float',
        'stock_returned_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function trader(): BelongsTo
    {
        return $this->belongsTo(Trader::class);
    }

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class);
    }

    public function canMoveTo(string $status): bool
    {
        return in_array($status, self::FLOW[$this->status] ?? [], true);
    }
}
