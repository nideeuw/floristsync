<?php

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasAuditColumns;

    protected $fillable = [
        'setting_key',
        'setting_value',
        'is_active',
    ];
    protected $casts = ['is_active' => 'boolean'];
}
