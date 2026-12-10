<x-staff-layout title="Import products">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="font-display text-4xl font-semibold">Import products</h1>
            <a href="{{ route('admin.products.index') }}" class="btn-secondary">Back to products</a>
        </div>

        <div class="rounded-[2rem] bg-white p-6 shadow-sm ring-1 ring-blush/60 md:p-8">
            <form method="POST" action="{{ route('admin.products.import.store') }}" enctype="multipart/form-data" class="space-y-5">
                @csrf

                <div>
                    <label for="import_file" class="mb-1 block text-sm font-medium">CSV file</label>
                    <input id="import_file" type="file" name="file" accept=".csv,.txt,text/csv,text/plain" required
                        class="block w-full rounded-2xl border border-blush bg-white p-3 text-sm file:mr-4 file:rounded-full file:border-0 file:bg-sage/30 file:px-4 file:py-2 file:text-sm file:font-semibold">
                    @error('file')
                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                    <p class="mt-1 text-xs text-ink/60">CSV or TXT, up to {{ $maxMb }} MB and {{ number_format($maxRows, 0, ',', '.') }} rows. Comma or semicolon separated.</p>
                </div>

                <button class="btn-primary px-7 py-3" data-testid="import-submit">Upload and import</button>
            </form>
        </div>

        <div class="rounded-[2rem] bg-white p-6 text-sm shadow-sm ring-1 ring-blush/60 md:p-8">
            <h2 class="font-display text-2xl font-semibold">How it works</h2>
            <ul class="mt-3 list-inside list-disc space-y-1.5 text-ink/80">
                <li>Required columns: <strong>product_name</strong>, <strong>category</strong>, <strong>price</strong>. Optional: stock, status, description, weight_gram.</li>
                <li>A product is identified by its name and category. Uploading the same file again does not create duplicates.</li>
                <li>Stock is added only when a product is created. For existing products only price, description, status and weight are updated.</li>
                <li>The category must already exist. Rows with problems are skipped and listed with their line number.</li>
            </ul>
            <a href="{{ route('admin.products.import.template') }}" class="mt-4 inline-flex items-center gap-1 font-medium text-moss hover:text-ink">
                <x-ui.icon name="arrow-left" class="h-4 w-4 -rotate-90" /> Download the template
            </a>
        </div>
    </div>
</x-staff-layout>
