<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationLog extends Model
{
    protected $fillable = ['direction', 'endpoint', 'idempotency_key', 'status_code', 'ok', 'error', 'payload'];

    protected $casts = ['ok' => 'boolean', 'payload' => 'array'];
}
