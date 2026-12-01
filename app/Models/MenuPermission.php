<?php

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuPermission extends Model
{
    use HasAuditColumns;

    protected $fillable = [
        'menu_id',
        'role_id',
        'is_view',
        'is_add',
        'is_edit',
        'is_delete',
        'is_approve',
        'is_publish',
        'is_active',
    ];
    protected $casts   = [
        'is_view'    => 'boolean',
        'is_add'     => 'boolean',
        'is_edit'    => 'boolean',
        'is_delete'  => 'boolean',
        'is_approve' => 'boolean',
        'is_publish' => 'boolean',
        'is_active'  => 'boolean',
    ];

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
