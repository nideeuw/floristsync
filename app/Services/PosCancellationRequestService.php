<?php

namespace App\Services;

use App\Models\PosCancellationRequest;
use App\Models\Transaction;
use App\Models\User;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Cancellation of a POS sale the cashier can no longer cancel directly: the cashier asks, the owner decides.
 */
class PosCancellationRequestService
{
    public function __construct(
        private PosCancellationService $cancellations,
        private ShiftService $shifts,
        private AuditService $audit,
    ) {}

    public function paginate(?string $status, int $perPage = 15): LengthAwarePaginator
    {
        return PosCancellationRequest::query()
            ->with(['transaction.payment', 'requester:id,name', 'decider:id,name'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function forCashier(User $cashier, int $perPage = 5): LengthAwarePaginator
    {
        return PosCancellationRequest::query()
            ->where('requested_by', $cashier->id)
            ->with(['transaction', 'decider:id,name'])
            ->latest('id')
            ->paginate($perPage, pageName: 'requests')
            ->withQueryString();
    }

    public function pendingCount(): int
    {
        return PosCancellationRequest::pending()->count();
    }

    public function submit(Transaction $transaction, User $cashier, string $reason, string $refundMethod): PosCancellationRequest
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new DomainException('Cancellation reason is required.');
        }

        return DB::transaction(function () use ($transaction, $cashier, $reason, $refundMethod) {
            // The lock makes a double click wait, so the second one sees the first request.
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->cashier_id !== (int) $cashier->id) {
                throw new DomainException('You can only request a cancellation of your own transactions.');
            }

            $existing = $locked->cancellationRequest;

            if ($existing !== null) {
                throw new DomainException($existing->isPending()
                    ? 'A cancellation request for this transaction is already waiting for a decision.'
                    : "A cancellation request for this transaction was already {$existing->status}.");
            }

            $this->cancellations->ensureCompletedPosSale($locked);

            if ($locked->canBeCancelledAtPos()) {
                throw new DomainException('This transaction can still be cancelled directly.');
            }

            $this->cancellations->ensureRefundMethod($locked, $refundMethod);

            $request = PosCancellationRequest::create([
                'transaction_id' => $locked->id,
                'requested_by' => $cashier->id,
                'reason' => $reason,
                'refund_method' => $refundMethod,
                'status' => PosCancellationRequest::PENDING,
            ]);

            $this->audit->log('pos.cancellation_requested', 'transaction', $locked->id, null, [
                'request_id' => $request->id,
                'reason' => $reason,
                'refund_method' => $refundMethod,
            ], userId: $cashier->id);

            return $request;
        });
    }

    /** The sale, the stock, the cash drawer and the audit log change together or not at all. */
    public function approve(PosCancellationRequest $request, User $decider, ?string $note = null): PosCancellationRequest
    {
        return DB::transaction(function () use ($request, $decider, $note) {
            $locked = $this->lockPending($request);

            // Same lock as ShiftService::open(), so no shift can start between this check and the save.
            $cashier = User::whereKey($locked->requested_by)->lockForUpdate()->firstOrFail();
            $transaction = Transaction::whereKey($locked->transaction_id)->lockForUpdate()->firstOrFail();

            $this->cancellations->ensureCompletedPosSale($transaction);
            $this->cancellations->void($transaction, $decider, $locked->reason, $locked->refund_method);

            $locked->update([
                'status' => PosCancellationRequest::APPROVED,
                'decided_by' => $decider->id,
                'decided_at' => now(),
                'decision_note' => $this->clean($note),
                'refund_shift_id' => $this->shifts->currentLocked($cashier)?->id,
            ]);

            $this->audit->log('pos.cancellation_approved', 'transaction', $transaction->id,
                ['status' => Transaction::COMPLETED],
                [
                    'status' => Transaction::CANCELLED,
                    'request_id' => $locked->id,
                    'reason' => $locked->reason,
                    'refund_method' => $locked->refund_method,
                    'refund_shift_id' => $locked->refund_shift_id,
                    'note' => $locked->decision_note,
                ], userId: $decider->id);

            return $locked;
        });
    }

    public function reject(PosCancellationRequest $request, User $decider, string $note): PosCancellationRequest
    {
        $note = $this->clean($note) ?? throw new DomainException('A note is required to reject a request.');

        return DB::transaction(function () use ($request, $decider, $note) {
            $locked = $this->lockPending($request);

            $locked->update([
                'status' => PosCancellationRequest::REJECTED,
                'decided_by' => $decider->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            $this->audit->log('pos.cancellation_rejected', 'transaction', $locked->transaction_id, null, [
                'request_id' => $locked->id,
                'note' => $note,
            ], userId: $decider->id);

            return $locked;
        });
    }

    private function lockPending(PosCancellationRequest $request): PosCancellationRequest
    {
        $locked = PosCancellationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isPending()) {
            throw new DomainException("This request was already {$locked->status}.");
        }

        return $locked;
    }

    private function clean(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $note;
    }
}
