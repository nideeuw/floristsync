<x-staff-layout title="Cancellation Requests" subtitle="POS sales that a cashier can no longer cancel directly.">

    <nav aria-label="Filter by status" class="mb-4 flex flex-wrap gap-2">
        @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $value => $label)
        <a href="{{ route('admin.cancellation-requests', ['status' => $value]) }}"
            @if ($status === $value) aria-current="true" @endif
            class="{{ $status === $value ? 'btn-primary' : 'btn-outline' }}">{{ $label }}</a>
        @endforeach
    </nav>

    @if ($requests->isEmpty())
    <x-ui.empty-state icon="circle-x"
        :title="$status === 'all' ? 'No cancellation requests yet' : 'No '.$status.' requests'"
        description="Requests sent by a cashier appear here." />
    @else
    <x-ui.table class="[&_table]:min-w-[56rem]">
        <x-slot:head>
            <th>Order</th>
            <th>Requested</th>
            <th>Cashier</th>
            <th>Payment</th>
            <th>Total</th>
            <th>Reason</th>
            <th>Status</th>
            <th class="text-right">Action</th>
        </x-slot:head>

        <x-slot:body>
            @foreach ($requests as $item)
            <tr>
                <td class="font-mono text-xs font-semibold">{{ $item->transaction->order_number }}</td>
                <td class="whitespace-nowrap">{{ $item->created_on?->format('d M Y, H:i') }}</td>
                <td>{{ $item->requester?->name ?? '-' }}</td>
                <td class="uppercase">{{ $item->transaction->payment?->payment_method ?? '-' }}</td>
                <td class="whitespace-nowrap">{{ rupiah($item->transaction->total) }}</td>
                <td class="max-w-xs break-words">{{ $item->reason }}</td>
                <td><x-status-badge :status="$item->status" /></td>
                <td class="text-right">
                    <a href="{{ route('admin.cancellation-requests.show', $item) }}" data-testid="review-request-{{ $item->id }}"
                        class="whitespace-nowrap font-semibold text-moss hover:underline">{{ $item->isPending() ? 'Review' : 'View' }}</a>
                </td>
            </tr>
            @endforeach
        </x-slot:body>

        <x-slot:footer>{{ $requests->links() }}</x-slot:footer>
    </x-ui.table>
    @endif
</x-staff-layout>
