<?php

namespace App\Services;

use App\Models\Shift;
use App\Models\Transaction;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class PosCancellationService
{
    public const REFUND_METHODS = ['cash', 'debit', 'qris_manual'];

    public function __construct(
        private InventoryService $inventory,
    ) {}

    public function cancel(Transaction $transaction, User $cashier, string $reason, ?string $refundMethod = null): Transaction
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new DomainException('Cancellation reason is required.');
        }

        $refundMethod = trim((string) $refundMethod);

        if ($refundMethod === '') {
            throw new DomainException('Refund method is required.');
        }

        if (! in_array($refundMethod, self::REFUND_METHODS, true)) {
            throw new DomainException('Invalid refund method.');
        }

        DB::transaction(function () use ($transaction, $cashier, $reason, $refundMethod) {
            $locked = Transaction::whereKey($transaction->id)
                ->with('payment')
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->transaction_type === Transaction::TYPE_POS && (int) $locked->cashier_id !== (int) $cashier->id) {
                throw new DomainException('You can only cancel your own transactions.');
            }

            $this->ensureCompletedPosSale($locked);

            // Keeps the shift from being closed and counted while this sale is being cancelled.
            $locked->setRelation('shift', Shift::whereKey($locked->shift_id)->sharedLock()->first());

            if (! $locked->canBeCancelledAtPos()) {
                throw new DomainException('Please ask the owner.');
            }

            $this->ensureRefundMethod($locked, $refundMethod);
            $this->void($locked, $cashier, $reason, $refundMethod);
        });

        app(AuditService::class)->log('pos.cancelled', 'transaction', $transaction->id, null, ['reason' => $reason, 'refund_method' => $refundMethod], userId: $cashier->id);

        return $transaction->refresh();
    }

    public function ensureCompletedPosSale(Transaction $transaction): void
    {
        if ($transaction->transaction_type !== Transaction::TYPE_POS) {
            throw new DomainException('Only POS transactions can be cancelled.');
        }

        if ($transaction->status === Transaction::CANCELLED) {
            throw new DomainException('This transaction has already been cancelled.');
        }

        if ($transaction->status !== Transaction::COMPLETED) {
            throw new DomainException('Only completed POS transactions can be cancelled.');
        }
    }

    public function ensureRefundMethod(Transaction $transaction, string $refundMethod): void
    {
        if (! in_array($refundMethod, self::REFUND_METHODS, true)) {
            throw new DomainException('Invalid refund method.');
        }

        if ($transaction->payment?->payment_method === 'qris' && $refundMethod !== 'qris_manual') {
            throw new DomainException('QRIS transactions must be refunded with qris_manual.');
        }
    }

    /**
     * Returns the stock and marks the sale as cancelled. Call it inside a database transaction that holds
     * a lock on the sale, after the checks above.
     */
    public function void(Transaction $transaction, User $actor, string $reason, string $refundMethod): void
    {
        foreach ($transaction->details()->with('product')->get() as $detail) {
            if ($detail->product) {
                $this->inventory->add(
                    $detail->product,
                    $detail->qty,
                    'cancel',
                    "POS transaction #{$transaction->id} cancelled"
                );
            }
        }

        $transaction->update([
            'status' => Transaction::CANCELLED,
            'cancel_reason' => $reason,
            'refund_method' => $refundMethod,
            'cancelled_by' => $actor->id,
            'cancelled_at' => now(),
        ]);
    }
}
