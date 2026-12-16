<?php

namespace App\Services;

use App\Models\Transaction;
use DomainException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Midtrans\Config;
use Midtrans\CoreApi;
use Midtrans\Notification;
use Midtrans\Snap;
use Midtrans\Transaction as MidtransApi;
use Throwable;

class MidtransService
{
    private const ENABLED_PAYMENTS = ['credit_card', 'gopay', 'shopeepay', 'other_qris'];

    public const PAYMENT_WINDOW_MINUTES = Transaction::PAYMENT_WINDOW_MINUTES;

    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    public function chargeQris(Transaction $transaction): array
    {
        $payment = $transaction->payment;
        $orderId = $payment?->midtrans_order_id
            ?? 'FS-POS-'.$transaction->id.'-'.strtoupper(Str::random(6));

        if ($payment && ! $payment->midtrans_order_id) {
            $payment->update(['midtrans_order_id' => $orderId]);
        }

        $items = $transaction->details->map(fn ($d) => [
            'id' => (string) $d->product_id,
            'price' => (int) $d->unit_price,
            'quantity' => (int) $d->qty,
            'name' => Str::limit($d->product?->product_name ?? 'Product', 50, ''),
        ])->values()->all();

        $params = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $transaction->total,
            ],
            'qris' => [
                'acquirer' => 'gopay',
            ],
        ];

        if (! empty($items)) {
            $params['item_details'] = $items;
        }

        try {
            $response = CoreApi::charge($params);

            return json_decode(json_encode($response), true);
        } catch (Throwable $e) {
            throw $this->toDomainException($e);
        }
    }

    public function chargeCoreApi(Transaction $transaction, string $method, array $customer = [], array $extra = []): array
    {
        $payment = $transaction->payment;
        $orderId = $payment?->midtrans_order_id
            ?? ($transaction->transaction_type === Transaction::TYPE_POS
                ? 'FS-POS-'.$transaction->id.'-'.strtoupper(Str::random(6))
                : 'FS-'.$transaction->id.'-'.strtoupper(Str::random(6)));

        if ($payment && ! $payment->midtrans_order_id) {
            $payment->update(['midtrans_order_id' => $orderId]);
        }

        $items = $transaction->details->map(fn ($d) => [
            'id' => (string) $d->product_id,
            'price' => (int) $d->unit_price,
            'quantity' => (int) $d->qty,
            'name' => Str::limit($d->product?->product_name ?? 'Product', 50, ''),
        ])->values()->all();

        $shippingCost = (int) $transaction->total - (int) $transaction->details->sum('subtotal');

        if ($shippingCost > 0) {
            $items[] = ['id' => 'SHIPPING', 'price' => $shippingCost, 'quantity' => 1, 'name' => 'Shipping Cost'];
        }

        $customerDetails = array_filter([
            'first_name' => $customer['name'] ?? $transaction->user?->name ?? 'Customer',
            'email' => $customer['email'] ?? $transaction->user?->email,
            'phone' => $customer['phone'] ?? $transaction->user?->phone,
        ]);

        $params = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $transaction->total,
            ],
        ];

        if (! empty($items)) {
            $params['item_details'] = $items;
        }

        if (! empty($customerDetails)) {
            $params['customer_details'] = $customerDetails;
        }

        if ($method === 'qris') {
            $params['payment_type'] = 'qris';
            $params['qris'] = [
                'acquirer' => 'gopay',
            ];
        } elseif ($method === 'gopay') {
            $params['payment_type'] = 'gopay';
            $params['gopay'] = [
                'enable_callback' => true,
                'callback_url' => route('track', ['order' => $transaction->order_number]),
            ];
        } elseif ($method === 'shopeepay') {
            $params['payment_type'] = 'shopeepay';
            $params['shopeepay'] = [
                'callback_url' => route('track', ['order' => $transaction->order_number]),
            ];
        } elseif ($method === 'credit_card' || $method === 'card') {
            $tokenId = $extra['token_id'] ?? null;
            if (! $tokenId) {
                throw new DomainException('Card token is required for credit card payment.');
            }
            $params['payment_type'] = 'credit_card';
            $params['credit_card'] = [
                'token_id' => $tokenId,
                'authentication' => true,
            ];
        } else {
            throw new DomainException("Unsupported Core API payment method: {$method}");
        }

        try {
            $response = CoreApi::charge($params);

            return json_decode(json_encode($response), true);
        } catch (Throwable $e) {
            throw $this->toDomainException($e);
        }
    }

    public function createSnapToken(Transaction $transaction, array $customer = [], ?array $enabledPayments = null): string
    {
        $items = $transaction->details->map(fn ($d) => [
            'id' => (string) $d->product_id,
            'price' => (int) $d->unit_price,
            'quantity' => (int) $d->qty,
            'name' => Str::limit($d->product->product_name, 50, ''),
        ])->values()->all();

        $shippingCost = (int) $transaction->total - (int) $transaction->details->sum('subtotal');

        if ($shippingCost > 0) {
            $items[] = ['id' => 'SHIPPING', 'price' => $shippingCost, 'quantity' => 1, 'name' => 'Shipping Cost'];
        }

        return Snap::getSnapToken([
            'transaction_details' => [
                'order_id' => $transaction->payment->midtrans_order_id,
                'gross_amount' => (int) $transaction->total,
            ],
            'customer_details' => array_filter([
                'first_name' => $customer['name'] ?? 'Customer',
                'email' => $customer['email'] ?? null,
                'phone' => $customer['phone'] ?? null,
            ]),
            'item_details' => $items,
            'enabled_payments' => $enabledPayments ?? self::ENABLED_PAYMENTS,
            'expiry' => [
                'unit' => 'minutes',
                'duration' => self::PAYMENT_WINDOW_MINUTES,
            ],
        ]);
    }

    public function readNotification(): array
    {
        $payload = json_decode(request()->getContent(), true);

        if (! is_array($payload)) {
            throw new \InvalidArgumentException('Midtrans notification body is not valid JSON.');
        }

        $this->requireFields($payload, ['order_id', 'status_code', 'gross_amount', 'transaction_status', 'signature_key']);

        if (! $this->hasValidSignature($payload)) {
            throw new DomainException('Invalid Midtrans notification signature.');
        }

        // The SDK asks Midtrans for the status with transaction_id, which the signature does not cover.
        $this->requireFields($payload, ['transaction_id']);

        // Throws when Midtrans or the network fails: the controller answers 503 so Midtrans sends it again.
        $raw = (array) (new Notification)->getResponse();

        if ((string) ($raw['order_id'] ?? '') !== (string) $payload['order_id']) {
            throw new DomainException('Midtrans response does not match the notification.');
        }

        return [
            'order_id' => (string) $raw['order_id'],
            'transaction_status' => $raw['transaction_status'] ?? null,
            'fraud_status' => $raw['fraud_status'] ?? null,
            'payment_type' => $raw['payment_type'] ?? null,
            // Amount in the Midtrans response.
            'gross_amount' => $raw['gross_amount'] ?? null,
            // Amount in the signed notification body.
            'notified_gross_amount' => $payload['gross_amount'],
        ];
    }

    private function requireFields(array $payload, array $fields): void
    {
        foreach ($fields as $field) {
            if (! isset($payload[$field]) || ! is_scalar($payload[$field]) || trim((string) $payload[$field]) === '') {
                throw new \InvalidArgumentException("Midtrans notification is missing {$field}.");
            }
        }
    }

    public function cancelInvoice(string $orderId): void
    {
        try {
            MidtransApi::cancel($orderId);
        } catch (Throwable $e) {
            Log::warning("Midtrans cancel skipped for {$orderId}: {$e->getMessage()}");
        }
    }

    public function getStatus(string $orderId): ?array
    {
        try {
            return (array) MidtransApi::status($orderId);
        } catch (Throwable $e) {
            if ($this->errorCode($e) === 404) {
                return null;
            }

            throw $this->toDomainException($e);
        }
    }

    public function cancelTransaction(string $orderId): void
    {
        try {
            MidtransApi::cancel($orderId);
        } catch (Throwable $e) {
            throw $this->toDomainException($e);
        }
    }

    public function refundTransaction(string $orderId, array $params): array
    {
        try {
            $response = (array) MidtransApi::refund($orderId, $params);
        } catch (Throwable $e) {
            throw $this->toDomainException($e);
        }

        if (! in_array((string) ($response['status_code'] ?? ''), ['200', '201'], true)) {
            throw new DomainException($response['status_message'] ?? 'Midtrans rejected the refund.');
        }

        return $response;
    }

    private function errorCode(Throwable $e): int
    {
        if (preg_match('/HTTP status code: (\d+)/', $e->getMessage(), $match)) {
            return (int) $match[1];
        }

        return (int) $e->getCode();
    }

    private function toDomainException(Throwable $e): DomainException
    {
        Log::warning('Midtrans API error: '.$e->getMessage());

        if (preg_match('/API response: (\{.*\})/s', $e->getMessage(), $match)) {
            $body = json_decode($match[1], true);

            if (is_array($body) && ! empty($body['status_message'])) {
                return new DomainException($body['status_message'], 0, $e);
            }
        }

        return new DomainException('Midtrans is not reachable right now. Please try again.', 0, $e);
    }

    private function hasValidSignature(array $payload): bool
    {
        $signed = ($payload['order_id'] ?? '')
            .($payload['status_code'] ?? '')
            .($payload['gross_amount'] ?? '');
        $given = (string) ($payload['signature_key'] ?? '');

        // Midtrans signs with the Signature Secret Key, which is a different key from the Server Key.
        // The Server Key stays accepted too, for accounts where both have the same value.
        $secrets = array_filter([
            config('services.midtrans.signature_secret'),
            config('services.midtrans.server_key'),
        ]);

        foreach ($secrets as $secret) {
            if (hash_equals(hash('sha512', $signed.$secret), $given)) {
                return true;
            }
        }

        return false;
    }
}
