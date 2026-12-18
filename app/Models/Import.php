<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Import extends Model
{
    protected $fillable = [
        'filename', 'type', 'status', 'total_rows', 'created_rows',
        'updated_rows', 'failed_rows', 'report', 'user_id',
    ];

    protected $casts = ['report' => 'array'];
}
