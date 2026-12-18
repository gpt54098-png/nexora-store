<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trader extends Model
{
    protected $fillable = [
        'name', 'company_name', 'phone', 'email', 'credit_limit', 'opening_balance', 'is_active', 'user_id', 'erp_customer_id',
    ];

    protected $casts = [
        'credit_limit' => 'float',
        'opening_balance' => 'float',
        'is_active' => 'boolean',
    ];

    public function prices(): HasMany
    {
        return $this->hasMany(TraderPrice::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(AccountEntry::class);
    }

    /** Positive = the trader owes the company. */
    public function balance(): float
    {
        return round(
            (float) $this->opening_balance
            + (float) $this->entries()->sum('debit')
            - (float) $this->entries()->sum('credit'),
            2
        );
    }

    public function availableCredit(): float
    {
        return round($this->credit_limit - $this->balance(), 2);
    }
}
