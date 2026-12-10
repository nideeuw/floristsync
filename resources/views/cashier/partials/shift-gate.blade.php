{{-- Shown instead of the sales screen while the cashier has no shift to sell in. --}}
<div class="flex h-full items-center justify-center overflow-y-auto p-4">
    <div class="card w-full max-w-md p-6">
        <x-ui.flash />

        @if ($shift)
        <div data-testid="shift-stale">
            <h1 class="text-xl font-bold">Close your previous shift first</h1>
            <p class="mt-2 text-sm text-gray-600">
                Shift #{{ $shift->id }} was opened on <strong>{{ $shift->opened_at->format('d M Y, H:i') }}</strong> and never closed.
                Count the cash drawer and close that shift, then open a new one for today.
            </p>
            <a href="{{ route('cashier.history', ['close' => 1]) }}" class="btn-primary mt-5 w-full py-3" data-testid="shift-stale-close">Count cash and close shift</a>
        </div>
        @else
        <h1 class="text-xl font-bold">Open Shift</h1>
        <p class="mt-2 text-sm text-gray-600">Count the cash in the drawer before your first sale. The shift stays open until you close it, also when you log out.</p>

        <form method="POST" action="{{ route('cashier.shift.open') }}" class="mt-5 space-y-4">
            @csrf
            <x-ui.field name="opening_cash" label="Opening cash (Rp)" type="number" min="0"
                :max="\App\Http\Requests\Pos\OpeningCashRequest::MAX_OPENING_CASH" step="1" inputmode="numeric"
                placeholder="e.g. 200000" hint="Enter 0 when the drawer is empty." required autofocus data-testid="shift-opening-cash" />

            <button type="submit" class="btn-primary w-full py-3" data-testid="shift-open">Open Shift</button>
        </form>
        @endif
    </div>
</div>
