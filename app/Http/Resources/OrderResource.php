<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Items, payment and customer appear only when the controller loaded them
 * (lists skip the items, details include them).
 *
 * @mixin \App\Models\Transaction
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'type' => $this->transaction_type,
            'status' => $this->status,
            'fulfillment' => $this->fulfillment,
            'total' => (int) $this->total,
            'shipping_cost' => (int) ($this->shipping_cost ?? 0),
            'courier' => $this->courier,
            'shipping_service' => $this->shipping_service_label,
            'tracking_number' => $this->tracking_number,
            'delivery_date' => $this->delivery_date?->toDateString(),
            'delivery_slot' => $this->delivery_slot_label,
            'card_message' => $this->card_message,
            'shipping' => $this->isDelivery() ? [
                'address' => $this->shipping_address,
                'phone' => $this->shipping_phone,
            ] : null,
            'payment' => $this->whenLoaded('payment', fn () => $this->payment ? [
                'method' => $this->payment->payment_method,
                'status' => $this->payment->payment_status,
            ] : null),
            'customer' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ] : null),
            'items' => $this->whenLoaded('details', fn () => $this->details->map(fn ($detail) => [
                'product_id' => $detail->product_id,
                'product_name' => $detail->product?->product_name,
                'qty' => (int) $detail->qty,
                'unit_price' => (int) $detail->unit_price,
                'subtotal' => (int) $detail->subtotal,
            ])->values()->all()),
            'created_at' => $this->created_on?->toIso8601String(),
        ];
    }
}
