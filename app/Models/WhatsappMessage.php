<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'order_id', 'audience', 'phone', 'template', 'body', 'status', 'attempts', 'error', 'sent_at',
    ];

    protected $casts = ['sent_at' => 'datetime'];
}
