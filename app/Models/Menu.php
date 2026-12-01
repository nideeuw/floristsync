<?php

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Menu extends Model
{
    use HasAuditColumns;

    protected $fillable = [
        'menu_name',
        'parent_id',
        'order_no',
        'menu_level',
        'menu_behavior',
        'module_group',
        'menu_mode',
        'menu_icon',
        'url_link',
        'is_active',
    ];
    protected $casts   = ['is_active' => 'boolean'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Menu::class, 'parent_id')->orderBy('order_no');
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(MenuPermission::class);
    }
}
