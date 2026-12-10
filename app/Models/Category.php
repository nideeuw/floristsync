<?php

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use App\Services\CategoryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Category extends Model
{
    use HasFactory, HasAuditColumns;

    protected $fillable = [
        'category_name',
        'description',
        'is_active',
    ];
    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => CategoryService::forgetOptions());
        static::deleted(fn () => CategoryService::forgetOptions());
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
