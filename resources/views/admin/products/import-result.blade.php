@php
    $running = in_array($import['state'], ['queued', 'processing'], true);
    $failedCount = (int) ($import['failed_count'] ?? 0);
    $shown = count($import['failed'] ?? []);
@endphp

<x-staff-layout title="Import result">
    <div class="mx-auto max-w-4xl space-y-6"
        @if ($running) x-data x-init="setTimeout(() => window.location.reload(), 3000)" @endif>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="font-display text-4xl font-semibold">Import result</h1>
                <p class="mt-1 text-sm text-ink/60">{{ $import['filename'] ?? 'File' }}</p>
            </div>
            <a href="{{ route('admin.products.import') }}" class="btn-secondary">Import another file</a>
        </div>

        @if (session('success'))
        <div class="rounded-xl bg-sage/30 px-4 py-3 text-sm">{{ session('success') }}</div>
        @endif

        @if ($running)
        <div class="rounded-2xl bg-blush/40 px-5 py-4 text-sm">
            <p class="font-semibold">{{ $import['state'] === 'queued' ? 'Waiting in the queue...' : 'Importing...' }}</p>
            <p class="text-ink/60">This page refreshes by itself.</p>
        </div>
        @elseif ($import['state'] === 'failed')
        <div role="alert" class="rounded-2xl bg-red-100 px-5 py-4 text-sm text-red-800 ring-1 ring-red-300">
            <p class="font-semibold">The import could not be completed.</p>
            <p class="mt-1">{{ $import['message'] }}</p>
        </div>
        @else
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([['Rows read', $import['total']], ['Created', $import['created']], ['Updated', $import['updated']], ['Unchanged', $import['unchanged']]] as [$label, $value])
            <div class="rounded-2xl bg-white p-4 text-center shadow-sm ring-1 ring-blush/60">
                <p class="text-2xl font-bold text-moss" data-testid="import-{{ \Illuminate\Support\Str::slug($label) }}">{{ number_format((int) $value, 0, ',', '.') }}</p>
                <p class="text-xs text-ink/60">{{ $label }}</p>
            </div>
            @endforeach
        </div>

        @if ($failedCount > 0)
        <div class="rounded-[2rem] bg-white p-6 shadow-sm ring-1 ring-red-200">
            <h2 class="font-display text-2xl font-semibold text-red-700">{{ number_format($failedCount, 0, ',', '.') }} {{ \Illuminate\Support\Str::plural('row', $failedCount) }} skipped</h2>
            <p class="mt-1 text-sm text-ink/60">Fix these lines in your file and upload it again. Rows that were already saved are not duplicated.</p>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-blush/80 text-xs uppercase tracking-wider text-ink/60">
                            <th class="py-2 pr-4">Line</th>
                            <th class="py-2">Problem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($import['failed'] as $row)
                        <tr class="border-b border-blush/40 align-top" data-testid="import-failed-row">
                            <td class="py-2 pr-4 font-semibold">{{ $row['line'] }}</td>
                            <td class="py-2 text-red-700">
                                @foreach ($row['errors'] as $error)
                                <p>{{ $error }}</p>
                                @endforeach
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($failedCount > $shown)
            <p class="mt-3 text-xs text-ink/60">Showing the first {{ $shown }} problems.</p>
            @endif
        </div>
        @else
        <div class="rounded-2xl bg-sage/30 px-5 py-4 text-sm font-medium">Every row was imported without problems.</div>
        @endif
        @endif
    </div>
</x-staff-layout>
