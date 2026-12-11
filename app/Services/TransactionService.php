<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TransactionService
{
    private const FAILED_STATUSES = ['deny', 'cancel', 'expire', 'failure'];

    private const AFTER_PAYMENT_STATUSES = ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'];

    // Every transaction_status Midtrans can send. Anything else is logged and ignored.
    private const KNOWN_STATUSES = ['pending', 'authorize', 'capture', 'settlement', 'deny', 'cancel', 'expire', 'failure', 'refund', 'partial_refund', 'chargeback', 'partial_chargeback'];

    public function __construct(
        private InventoryService $inventory,
        private MidtransService $midtrans,
        private ShippingService $shipping,
        private NotificationService $notifications,
        private ShiftService $shifts,
    ) {}

    public function createPosTransaction(
        array $items,
        int $cashierId,
        string $paymentMethod,
        int $paidAmount = 0,
        ?int $userId = null,
        ?string $notes = null
    ): Transaction {
        return DB::transaction(function () use ($items, $cashierId, $paymentMethod, $paidAmount, $userId, $notes) {
            [$rows, $subtotal] = $this->prepareItems($items);

            if ($paymentMethod === 'cash' && $paidAmount < $subtotal) {
                throw new DomainException('Cash payment is not enough.');
            }

            $shift = $this->shifts->requireActive(User::findOrFail($cashierId));

            $isQris = $paymentMethod === 'qris';

            $transaction = Transaction::create([
                'user_id' => $userId,
                'cashier_id' => $cashierId,
                'shift_id' => $shift->id,
                'transaction_type' => Transaction::TYPE_POS,
                'status' => $isQris ? Transaction::PENDING_PAYMENT : Transaction::COMPLETED,
                'notes' => $notes,
                'total' => $subtotal,
            ]);

            $this->saveDetailsAndReduceStock($transaction, $rows);

            Payment::create([
                'transaction_id' => $transaction->id,
                'midtrans_order_id' => $isQris ? 'FS-POS-'.$transaction->id.'-'.strtoupper(Str::random(6)) : null,
                'payment_method' => $paymentMethod,
                'payment_status' => $isQris ? 'pending' : 'settlement',
                'amount' => $subtotal,
                'cash_received' => $paymentMethod === 'cash' ? $paidAmount : null,
                'payment_date' => $isQris ? null : now(),
            ]);

            return $transaction->load('details.product', 'payment', 'user');
        });
    }

    public function createOnlineTransaction(array $items, array $customer, array $delivery, int $userId): Transaction
    {
        $isDelivery = $delivery['method'] === 'delivery';

        $shippingCost = $isDelivery
            ? $this->shipping->getServiceCost(
                (int) $delivery['destination_id'],
                $this->shipping->calculateWeight($items),
                $delivery['courier'],
                $delivery['service'],
            )
            : 0;

        $transaction = DB::transaction(function () use ($items, $customer, $delivery, $userId, $isDelivery, $shippingCost) {
            [$rows, $subtotal] = $this->prepareItems($items);

            $transaction = Transaction::create([
                'user_id' => $userId,
                'transaction_type' => Transaction::TYPE_ONLINE,
                'status' => Transaction::PENDING_PAYMENT,
                'shipping_address' => $isDelivery
                    ? "{$customer['name']} ({$customer['phone']})\n{$delivery['address']}"
                    : null,
                'courier' => $isDelivery ? $delivery['courier'] : null,
                'destination_id' => $isDelivery ? (int) $delivery['destination_id'] : null,
                'shipping_origin_id' => $isDelivery ? (int) app(SettingService::class)->get('shipping_origin_id', config('services.rajaongkir.origin_id')) : null,
                'shipping_phone' => $isDelivery ? $customer['phone'] : null,
                'shipping_cost' => $isDelivery ? (int) $shippingCost : null,
                'shipping_service' => $isDelivery ? Str::limit((string) $delivery['service'], 20, '') : null,
                'notes' => $customer['notes'] ?? null,
                'total' => $subtotal + $shippingCost,
            ]);

            $this->saveDetailsAndReduceStock($transaction, $rows);

            $payment = Payment::create([
                'transaction_id' => $transaction->id,
                'midtrans_order_id' => 'FS-'.$transaction->id.'-'.strtoupper(Str::random(6)),
                'payment_status' => 'pending',
                'amount' => $transaction->total,
            ]);

            $payment->attempts()->create([
                'midtrans_order_id' => $payment->midtrans_order_id,
                'status' => 'pending',
            ]);

            return $transaction->load('details.product', 'payment');
        });

        try {
            $token = $this->midtrans->createSnapToken($transaction, $customer);
            $transaction->payment->update(['snap_token' => $token]);
        } catch (Throwable $e) {
            $this->cancel($transaction);
            Log::error('Snap token failed for order #'.$transaction->id.': '.$e->getMessage());

            throw new \RuntimeException('Payment could not be started right now. Please try again.', 0, $e);
        }

        return $transaction;
    }

    public function resumePayment(Transaction $transaction): Transaction
    {
        $transaction->loadMissing('details.product', 'payment', 'user');

        if (! $transaction->canResumePayment()) {
            throw new DomainException('This order can no longer be paid. Please place a new order.');
        }

        $payment = $transaction->payment;

        if (! $payment || ! $payment->midtrans_order_id) {
            throw new DomainException('Payment data for this order was not found.');
        }

        $remote = $this->midtrans->getStatus($payment->midtrans_order_id);
        $remoteStatus = $remote === null || (string) ($remote['status_code'] ?? '') === '404'
            ? null
            : ($remote['transaction_status'] ?? null);

        if (in_array($remoteStatus, ['settlement', 'capture'], true) || in_array($remoteStatus, self::FAILED_STATUSES, true)) {
            $this->updatePaymentStatus([
                'order_id' => $payment->midtrans_order_id,
                'transaction_status' => $remoteStatus,
                'fraud_status' => $remote['fraud_status'] ?? null,
                'payment_type' => $remote['payment_type'] ?? null,
                'gross_amount' => $remote['gross_amount'] ?? null,
            ]);

            return $transaction->refresh();
        }

        return $transaction;
    }

    public function updatePaymentStatus(array $notification): void
    {
        $status = $notification['transaction_status'] ?? null;

        if (! is_string($status) || ! in_array($status, self::KNOWN_STATUSES, true)) {
            Log::warning('Midtrans notification ignored: unknown transaction_status.', [
                'order_id' => $notification['order_id'] ?? null,
                'transaction_status' => is_scalar($status) ? $status : null,
            ]);

            return;
        }

        DB::transaction(function () use ($notification, $status) {
            $orderId = $notification['order_id'] ?? null;

            // Every Midtrans order id of an order is kept as a payment attempt, so a late notification for an
            // older attempt still finds its order. POS sales and old rows fall back to payments.midtrans_order_id.
            $attempt = $orderId
                ? PaymentAttempt::where('midtrans_order_id', $orderId)->lockForUpdate()->first()
                : null;

            $payment = $attempt
                ? Payment::whereKey($attempt->payment_id)->lockForUpdate()->first()
                : ($orderId ? Payment::where('midtrans_order_id', $orderId)->lockForUpdate()->first() : null);

            if (! $payment) {
                Log::warning('Midtrans notification for an unknown order.', ['order_id' => $orderId]);

                throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(Payment::class, [(string) $orderId]);
            }

            $this->assertAmountMatches($payment, $notification);

            $transaction = Transaction::whereKey($payment->transaction_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($attempt !== null && $payment->midtrans_order_id !== $orderId) {
                // An older attempt: the member switched payment method after it was created.
                $attempt->update([
                    'status' => $status,
                    'method' => $notification['payment_type'] ?? $attempt->method,
                ]);

                if (! $this->isPaid($notification)) {
                    // An older invoice that expired or was cancelled changes nothing about the order.
                    return;
                }

                if ($payment->payment_date !== null) {
                    // The order is already paid through another attempt, so this one is a double payment.
                    Log::error("Order #{$transaction->id} was paid twice. Payment {$orderId} needs a refund.");

                    try {
                        $this->notifyLatePayment(
                            $transaction,
                            'Duplicate payment needs a refund',
                            "Order #{$transaction->id} was paid twice. The payment {$orderId} must be refunded in the Midtrans dashboard."
                        );
                    } catch (Throwable $e) {
                        Log::error("Duplicate payment notification for order #{$transaction->id} failed: {$e->getMessage()}");
                    }

                    return;
                }

                // Not paid yet: the money is on this older attempt, so the order follows it.
                $previousOrderId = $payment->midtrans_order_id;

                PaymentAttempt::where('midtrans_order_id', $previousOrderId)->first()?->update(['status' => 'cancel']);

                $payment->update([
                    'midtrans_order_id' => $orderId,
                    'payment_method' => $notification['payment_type'] ?? $payment->payment_method,
                ]);

                if ($transaction->status === Transaction::PENDING_PAYMENT && $previousOrderId) {
                    // Close the newer invoice, so the member cannot pay the same order twice.
                    $this->midtrans->cancelInvoice($previousOrderId);
                }
            }

            if ($payment->payment_date !== null && ! in_array($status, self::AFTER_PAYMENT_STATUSES, true) && ! ($status === 'settlement' && $payment->payment_status === 'capture')) {
                return;
            }

            $attempt?->update([
                'status' => $status,
                'method' => $notification['payment_type'] ?? $attempt->method,
            ]);

            $payment->update([
                'payment_status' => $status,
                'payment_method' => $notification['payment_type'] ?? $payment->payment_method,
            ]);

            if (in_array($status, ['refund', 'partial_refund'], true)) {
                app(PaymentReversalService::class)->recordRefund($payment, $notification);
            }

            if ($this->isPaid($notification)) {
                $this->markPaid($payment, $transaction);
            } elseif ($status === 'expire' || (! $transaction->canResumePayment() && in_array($status, self::FAILED_STATUSES, true))) {
                $this->cancel($transaction);
            }
        });
    }

    public function cancel(Transaction $transaction): void
    {
        $remoteOrderId = DB::transaction(function () use ($transaction) {
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== Transaction::PENDING_PAYMENT) {
                return null;
            }

            foreach ($locked->details()->with('product')->get() as $detail) {
                $this->inventory->add($detail->product, $detail->qty, 'cancel', "Order #{$locked->id} cancelled");
            }

            $locked->update(['status' => Transaction::CANCELLED]);

            $payment = $locked->payment;
            $remoteOrderId = null;

            if ($payment && $payment->payment_status === 'pending') {
                if ($payment->snap_token || $payment->midtrans_order_id) {
                    $remoteOrderId = $payment->midtrans_order_id;
                }

                $payment->update(['payment_status' => 'cancel']);
            }

            return $remoteOrderId;
        });

        $transaction->refresh();

        if ($remoteOrderId) {
            $this->midtrans->cancelInvoice($remoteOrderId);
        }
    }

    public function inputTrackingNumber(Transaction $transaction, string $trackingNumber): Transaction
    {
        if (! $transaction->isDelivery() || $transaction->status !== Transaction::PROCESSING) {
            throw new DomainException('Tracking number can only be set for delivery orders that are being processed.');
        }

        $transaction->update(['tracking_number' => $trackingNumber, 'status' => Transaction::SHIPPED, 'shipped_at' => now()]);

        $this->notifyStatus($transaction, "Your order #{$transaction->id} has been shipped. Tracking number: {$trackingNumber}.");

        return $transaction;
    }

    /**
     * Next statuses an online order may be moved to by hand.
     * Pickup: processing -> ready_for_pickup -> completed.
     * Delivery: processing -> shipped (tracking number) -> completed.
     * Used by both the web and the api order controllers.
     *
     * @return array<int, string>
     */
    public function allowedNextStatuses(Transaction $transaction): array
    {
        if ($transaction->transaction_type !== Transaction::TYPE_ONLINE) {
            return [];
        }

        return match (true) {
            $transaction->status === Transaction::PROCESSING && ! $transaction->isDelivery() => [Transaction::READY_FOR_PICKUP],
            in_array($transaction->status, [Transaction::READY_FOR_PICKUP, Transaction::SHIPPED], true) => [Transaction::COMPLETED],
            default => [],
        };
    }

    public function confirmReceived(Transaction $transaction, User $user): Transaction
    {
        return DB::transaction(function () use ($transaction, $user) {
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->first();

            if (! $locked || $locked->user_id !== $user->id) {
                throw new DomainException('This order does not belong to you.');
            }

            if ($locked->transaction_type !== Transaction::TYPE_ONLINE
                || ! $locked->isDelivery()
                || $locked->status !== Transaction::SHIPPED) {
                throw new DomainException('Only a shipped delivery order can be confirmed as received.');
            }

            return $this->changeStatus($locked, Transaction::COMPLETED);
        });
    }

    public function changeStatus(Transaction $transaction, string $newStatus): Transaction
    {
        if ($transaction->transaction_type !== Transaction::TYPE_ONLINE || in_array($transaction->status, [Transaction::PENDING_PAYMENT, Transaction::CANCELLED], true)) {
            throw new DomainException('This order status cannot be changed.');
        }

        $transaction->update(['status' => $newStatus]);

        $label = str_replace('_', ' ', $newStatus);
        $this->notifyStatus($transaction, "Your order #{$transaction->id} is now: {$label}.");

        return $transaction;
    }

    private function isPaid(array $notification): bool
    {
        $status = $notification['transaction_status'];

        return $status === 'settlement'
            || ($status === 'capture' && ($notification['fraud_status'] ?? null) === 'accept');
    }

    private function markPaid(Payment $payment, Transaction $transaction): void
    {
        if ($transaction->status === Transaction::CANCELLED) {
            Log::warning("Payment {$payment->midtrans_order_id} was paid after order #{$transaction->id} was cancelled.");

            $this->refundLatePayment($transaction);

            return;
        }

        if ($transaction->status !== Transaction::PENDING_PAYMENT) {
            return;
        }

        $payment->update(['payment_date' => now()]);

        if ($transaction->transaction_type === Transaction::TYPE_POS) {
            $transaction->update(['status' => Transaction::COMPLETED]);

            return;
        }

        $transaction->update(['status' => Transaction::PROCESSING]);

        \App\Events\OrderPaid::dispatch($transaction->id);

        $this->notifications->notifyRoles(
            [Role::ADMIN_ORDER],
            'New paid order',
            "Order #{$transaction->id} has been paid and is ready to be processed.",
            'new_order',
            route('admin.orders.show', $transaction->id, false)
        );

        if ($transaction->user_id) {
            $this->notifications->notifyUser(
                $transaction->user_id,
                'Payment received',
                "Your order #{$transaction->id} is being processed.",
                'order_status',
                route('track', ['order' => $transaction->order_number], false)
            );
        }
    }

    private function refundLatePayment(Transaction $transaction): void
    {
        // Reload the payment: updatePaymentStatus has just changed it.
        $transaction->load('payment');

        $reason = null;

        try {
            app(PaymentReversalService::class)->refund($transaction);
        } catch (DomainException $e) {
            $reason = $e->getMessage();
        }

        if ($reason === null) {
            Log::info("Late payment of order #{$transaction->id} was returned to the customer through Midtrans.");

            $title = 'Late payment refunded';
            $message = "Order #{$transaction->id} was paid after it was cancelled. The payment was returned to the customer through Midtrans.";
        } else {
            Log::error("Refund of the late payment of order #{$transaction->id} failed: {$reason}");

            $title = 'Late payment needs a refund';
            $message = "Order #{$transaction->id} was paid after it was cancelled, but the refund failed ({$reason}). Please check it in the Midtrans dashboard.";
        }

        // A problem with the notification must not fail the webhook.
        try {
            $this->notifyLatePayment($transaction, $title, $message);
        } catch (Throwable $e) {
            Log::error("Late payment notification for order #{$transaction->id} failed: {$e->getMessage()}");
        }
    }

    private function notifyLatePayment(Transaction $transaction, string $title, string $message): void
    {
        // Midtrans can send the same notification again, so the same text is only sent once.
        if (\App\Models\AppNotification::where('title', $title)->where('message', $message)->exists()) {
            return;
        }

        $arguments = [[Role::ADMIN_ORDER], $title, $message, 'order_status'];

        // POS sales have no page in the admin order area, so only online orders get a link.
        if ($transaction->transaction_type === Transaction::TYPE_ONLINE) {
            $arguments[] = route('admin.orders.show', $transaction->id, false);
        }

        $this->notifications->notifyRoles(...$arguments);
    }

    private function assertAmountMatches(Payment $payment, array $notification): void
    {
        $mustHaveAmount = in_array($notification['transaction_status'] ?? null, ['settlement', 'capture'], true);

        // gross_amount is the amount in the Midtrans response, notified_gross_amount the one in the signed body.
        foreach (['gross_amount', 'notified_gross_amount'] as $key) {
            $amount = $notification[$key] ?? null;

            if ($amount === null || $amount === '') {
                if ($key === 'gross_amount' && $mustHaveAmount) {
                    throw new DomainException("Amount is missing for order {$payment->midtrans_order_id}.");
                }

                continue;
            }

            if (! is_numeric($amount) || (int) round((float) $amount) !== (int) round((float) $payment->amount)) {
                throw new DomainException("Amount mismatch for order {$payment->midtrans_order_id}.");
            }
        }
    }

    private function notifyStatus(Transaction $transaction, string $message): void
    {
        if ($transaction->user_id) {
            $this->notifications->notifyUser(
                $transaction->user_id,
                'Order update',
                $message,
                'order_status',
                route('track', ['order' => $transaction->order_number], false)
            );
        }
    }

    private function prepareItems(array $items): array
    {
        $products = Product::available()
            ->whereIn('id', collect($items)->pluck('product_id'))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $rows = [];
        $subtotal = 0;

        foreach ($items as $item) {
            $product = $products->get($item['product_id']);

            if (! $product) {
                throw new DomainException('Some products were not found or are not available.');
            }

            $qty = (int) $item['qty'];
            $lineTotal = $product->price * $qty;
            $subtotal += $lineTotal;

            $rows[] = ['product' => $product, 'qty' => $qty, 'unit_price' => $product->price, 'subtotal' => $lineTotal];
        }

        return [$rows, $subtotal];
    }

    private function saveDetailsAndReduceStock(Transaction $transaction, array $rows): void
    {
        foreach ($rows as $row) {
            $transaction->details()->create([
                'product_id' => $row['product']->id,
                'qty' => $row['qty'],
                'unit_price' => $row['unit_price'],
                'subtotal' => $row['subtotal'],
            ]);

            $this->inventory->reduce($row['product'], $row['qty'], "Sale - order #{$transaction->id}");
        }
    }
}
