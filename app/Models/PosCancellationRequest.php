<?php

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosCancellationRequest extends Model
{
    use HasAuditColumns;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED];

    protected $fillable = [
        'transaction_id',
        'requested_by',
        'reason',
        'refund_method',
        'status',
        'decided_by',
        'decided_at',
        'decision_note',
        'refund_shift_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'decided_at' => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function refundShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'refund_shift_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }
}
