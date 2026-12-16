<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ImportProductsJob;
use App\Models\Category;
use App\Services\ProductImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    /** Upload limit in kilobytes. */
    private const MAX_KB = 2048;

    public function create(): View
    {
        return view('admin.products.import', [
            'maxMb' => self::MAX_KB / 1024,
            'maxRows' => ProductImportService::MAX_ROWS,
        ]);
    }

    public function store(Request $request, ProductImportService $imports): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'mimes:csv,txt', 'max:'.self::MAX_KB],
        ], [
            'file.required' => 'Please choose a CSV file to import.',
            'file.file' => 'The upload failed. Please try again.',
            'file.extensions' => 'The file must be a .csv or .txt file.',
            'file.mimes' => 'The file must be a plain text CSV file.',
            'file.max' => 'The file cannot be larger than '.(self::MAX_KB / 1024).' MB.',
        ]);

        $file = $request->file('file');
        $id = (string) Str::uuid();
        $path = Storage::disk('local')->putFileAs('imports', $file, $id.'.csv');

        $imports->markQueued($id, $request->user()->id, Str::limit($file->getClientOriginalName(), 100, ''));

        ImportProductsJob::dispatch($id, $path, $request->user()->id);

        return redirect()->route('admin.products.import.show', $id)
            ->with('success', 'File received. The import runs in the background.');
    }

    public function show(Request $request, string $importId, ProductImportService $imports): View
    {
        $import = $imports->status($importId);

        abort_if($import === null || (int) ($import['user_id'] ?? 0) !== (int) $request->user()->id, 404);

        return view('admin.products.import-result', ['import' => $import]);
    }

    public function template(): StreamedResponse
    {
        // One example row per real category, so uploading the template as it is works without any edit.
        $categories = Category::where('is_active', true)->orderBy('id')->limit(5)->pluck('category_name')->all();

        if ($categories === []) {
            $categories = ['Hand Bouquet'];
        }

        return response()->streamDownload(function () use ($categories) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['product_name', 'category', 'price', 'stock', 'status', 'description', 'weight_gram'], ',', '"', '');

            foreach ($categories as $i => $category) {
                fputcsv($out, ['Sample '.$category, $category, 150000 - ($i * 10000), 10, 'available', 'Example row: replace with your own product', 500], ',', '"', '');
            }

            fclose($out);
        }, 'products-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
