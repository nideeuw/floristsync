@php($days = $days ?? 7)

<div class="grid gap-6 lg:grid-cols-3">
    <div class="card p-5 lg:col-span-2">
        <h2 class="mb-3 font-semibold">Revenue (last {{ $days }} days)</h2>
        <div class="h-72"><canvas id="revenueChart" data-days="{{ $days }}"></canvas></div>
    </div>

    <div class="card p-5">
        <h2 class="mb-3 font-semibold">Top Categories (all time)</h2>
        <div class="h-72"><canvas id="categoryChart"></canvas></div>
    </div>
</div>

