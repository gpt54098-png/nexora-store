<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountEntry extends Model
{
    protected $fillable = ['trader_id', 'type', 'entry_date', 'debit', 'credit', 'order_number', 'note'];

    protected $casts = ['debit' => 'float', 'credit' => 'float', 'entry_date' => 'date'];

    public function trader(): BelongsTo
    {
        return $this->belongsTo(Trader::class);
    }
}
