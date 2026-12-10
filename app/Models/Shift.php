<?php

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use HasAuditColumns;

    protected $fillable = [
        'cashier_id',
        'opened_at',
        'closed_at',
        'opening_cash',
        'closing_cash_counted',
        'cash_difference',
        'created_by',
        'modified_by',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'is_active' => 'boolean',
        'opening_cash' => 'integer',
        'closing_cash_counted' => 'integer',
        'cash_difference' => 'integer',
    ];

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /** Still open, but from an earlier day. It must be closed before the cashier can sell again. */
    public function isStale(): bool
    {
        return $this->isOpen() && $this->opened_at !== null && $this->opened_at->lt(today());
    }
}
