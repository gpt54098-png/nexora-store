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
        'number', 'external_id', 'channel', 'status', 'sync_state', 'trader_id',
        'customer_name', 'phone', 'address',
        'shipping_zone_id', 'subtotal', 'shipping_fee', 'discount', 'total',
        'is_occasion', 'confirmation_required', 'confirmation_channel', 'confirmation_status',
        'deposit_required', 'deposit_percent', 'deposit_amount', 'deposit_status',
        'payment_method', 'notes', 'stock_returned_at', 'cancelled_at', 'cancel_reason',
        'erp_order_id', 'invoice_number', 'invoice_status', 'invoice_url',
        'sync_attempts', 'last_sync_error', 'last_sync_at',
    ];

    protected $casts = [
        'subtotal' => 'float',
        'shipping_fee' => 'float',
        'is_occasion' => 'boolean',
        'confirmation_required' => 'boolean',
        'deposit_required' => 'boolean',
        'deposit_percent' => 'integer',
        'deposit_amount' => 'float',
        'discount' => 'float',
        'total' => 'float',
        'stock_returned_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'last_sync_at' => 'datetime',
        'sync_attempts' => 'integer',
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
