@php($transaction = $cancellation->transaction)

<x-staff-layout :title="'Request for ' . $transaction->order_number">
    <x-slot:actions>
        <a href="{{ route('admin.cancellation-requests') }}" class="btn-outline">&larr; Back to requests</a>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="card p-5 text-sm">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Request</h2>
                    <x-status-badge :status="$cancellation->status" />
                </div>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs uppercase text-gray-500">Cashier</dt>
                        <dd>{{ $cancellation->requester?->name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase text-gray-500">Requested at</dt>
                        <dd>{{ $cancellation->created_on?->format('d M Y, H:i') }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs uppercase text-gray-500">Reason</dt>
                        <dd class="whitespace-pre-line break-words">{{ $cancellation->reason }}</dd>
                    </div>
                </dl>
            </div>

            <x-ui.table title="Items">
                <x-slot:head>
                    <th>Product</th>
                    <th>Qty</th>
                    <th>Unit price</th>
                    <th class="text-right">Subtotal</th>
                </x-slot:head>

                <x-slot:body>
                    @foreach ($transaction->details as $detail)
                    <tr>
                        <td>{{ $detail->product?->product_name ?? 'Unknown product' }}</td>
                        <td>{{ $detail->qty }}</td>
                        <td class="whitespace-nowrap">{{ rupiah($detail->unit_price) }}</td>
                        <td class="whitespace-nowrap text-right">{{ rupiah($detail->subtotal) }}</td>
                    </tr>
                    @endforeach
                </x-slot:body>

                <x-slot:footer>
                    <div class="flex justify-between font-bold"><span>Total</span><span>{{ rupiah($transaction->total) }}</span></div>
                </x-slot:footer>
            </x-ui.table>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-3 p-5 text-sm">
                <h2 class="font-semibold">Transaction</h2>
                <div class="flex justify-between gap-3"><span>Order</span><span class="font-mono text-xs">{{ $transaction->order_number }}</span></div>
                <div class="flex justify-between gap-3"><span>Sold at</span><span>{{ $transaction->created_on?->format('d M Y, H:i') }}</span></div>
                <div class="flex justify-between gap-3"><span>Shift</span><span>{{ $transaction->shift ? 'Shift #'.$transaction->shift->id : '-' }}</span></div>
                <div class="flex justify-between gap-3"><span>Payment method</span><span class="uppercase">{{ $transaction->payment?->payment_method ?? '-' }}</span></div>
                <div class="flex justify-between gap-3"><span>Refund by</span><span class="uppercase">{{ str_replace('_', ' ', $cancellation->refund_method) }}</span></div>
                <div class="flex items-center justify-between gap-3"><span>Status</span><x-status-badge :status="$transaction->status" /></div>
            </div>

            @if (! $cancellation->isPending())
            <div class="card space-y-3 p-5 text-sm">
                <h2 class="font-semibold">Decision</h2>
                <div class="flex justify-between gap-3"><span>{{ ucfirst($cancellation->status) }} by</span><span>{{ $cancellation->decider?->name ?? '-' }}</span></div>
                <div class="flex justify-between gap-3"><span>Decided at</span><span>{{ $cancellation->decided_at?->format('d M Y, H:i') }}</span></div>
                <div>
                    <div class="text-xs uppercase text-gray-500">Note</div>
                    <p class="whitespace-pre-line break-words">{{ $cancellation->decision_note ?? '-' }}</p>
                </div>
            </div>
            @else
            @can('decide', $cancellation)
            {{-- One note field, two buttons. The note is only required for Reject. --}}
            <div class="card space-y-4 p-5 text-sm" x-data="{ note: @js(old('decision_note', '')) }">
                <h2 class="font-semibold">Decision</h2>

                <form method="POST" action="{{ route('admin.cancellation-requests.reject', $cancellation) }}" data-live class="space-y-4">
                    @csrf
                    @method('PATCH')
                    <x-ui.textarea name="decision_note" label="Note for the cashier" maxlength="255" x-model="note" required
                        hint="Required when you reject the request." />
                    <button class="btn-outline w-full" data-testid="request-reject">Reject</button>
                </form>

                <form method="POST" action="{{ route('admin.cancellation-requests.approve', $cancellation) }}" data-live
                    data-confirm="{{ $transaction->order_number }} will be cancelled and its stock returned. This cannot be undone."
                    data-confirm-title="Approve this cancellation?"
                    data-confirm-label="Approve">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="decision_note" :value="note">
                    <button class="btn-primary w-full" data-testid="request-approve">Approve</button>
                </form>
            </div>
            @endcan
            @endif
        </div>
    </div>
</x-staff-layout>
