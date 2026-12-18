<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Stock extends Model
{
    protected $table = 'stock';

    protected $fillable = ['product_id', 'quantity', 'erp_version', 'erp_version_fetched_at'];

    protected $casts = [
        'quantity' => 'float',
        'erp_version' => 'integer',
        'erp_version_fetched_at' => 'datetime',
    ];

    /**
     * ADR-004: a stale copy is a warning, not a lock. The real check happens in
     * the ERP when the order is confirmed; this only tells the dashboard that
     * what it shows came from an older version than the ERP's current one.
     */
    public function versionIsStale(?int $erpVersion): bool
    {
        if ($erpVersion === null) {
            return false;
        }

        return $this->erp_version === null || $this->erp_version < $erpVersion;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
