<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use SplFileObject;

class ProductImportService
{
    public const REQUIRED_COLUMNS = ['product_name', 'category', 'price'];

    public const OPTIONAL_COLUMNS = ['stock', 'status', 'description', 'weight_gram'];

    public const MAX_ROWS = 5000;

    public const MAX_STORED_FAILURES = 500;

    public function __construct(private InventoryService $inventory) {}

    public function import(string $path, ?int $userId = null): array
    {
        if (is_file($path) && filesize($path) === 0) {
            throw new DomainException('The file is empty.');
        }

        try {
            $file = new SplFileObject($path, 'rb');
        } catch (RuntimeException) {
            throw new RuntimeException('The import file could not be opened.');
        }

        $delimiter = $this->detectDelimiter($file);
        ['map' => $map, 'width' => $width] = $this->readHeader($file, $delimiter);

        return $this->importRows($file, $delimiter, $map, $width, $userId);
    }

    private function importRows(SplFileObject $file, string $delimiter, array $map, int $width, ?int $userId): array
    {
        $categories = Category::where('is_active', true)
            ->get(['id', 'category_name'])
            ->keyBy(fn($category) => mb_strtolower(trim($category->category_name)));

        $result = ['total' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'failed_count' => 0, 'failed' => []];
        $seen = [];
        $line = 1;

        while (! $file->eof()) {
            $cells = $file->fgetcsv($delimiter, '"', '');

            if (! is_array($cells)) {
                continue;
            }

            $line++;

            if ($this->isBlank($cells)) {
                continue;
            }

            if ($result['total'] >= self::MAX_ROWS) {
                $this->fail($result, $line, ['The file has more than ' . self::MAX_ROWS . ' rows. Split it and import the rest separately.']);
                break;
            }

            $result['total']++;

            if (count($cells) > $width) {
                $this->fail($result, $line, ['The row has more columns than the header.']);

                continue;
            }

            $row = array_fill_keys(array_merge(self::REQUIRED_COLUMNS, self::OPTIONAL_COLUMNS), null);

            foreach ($map as $index => $name) {
                $row[$name] = $this->clean($cells[$index] ?? null);
            }

            if ($row['status'] !== null) {
                $row['status'] = mb_strtolower($row['status']);
            }

            $validator = Validator::make($row, $this->rules(), $this->messages(), $this->attributes());

            if ($validator->fails()) {
                $this->fail($result, $line, $validator->errors()->all());

                continue;
            }

            $category = $categories->get(mb_strtolower($row['category']));

            if (! $category) {
                $this->fail($result, $line, ["Category \"{$row['category']}\" does not exist or is not active."]);

                continue;
            }

            $key = $category->id . '|' . mb_strtolower($row['product_name']);

            if (isset($seen[$key])) {
                $this->fail($result, $line, ["Same product and category as line {$seen[$key]} in this file."]);

                continue;
            }

            $seen[$key] = $line;

            $result[$this->upsert($row, (int) $category->id, $userId)]++;
        }

        return $result;
    }

    private function upsert(array $row, int $categoryId, ?int $userId): string
    {
        return DB::transaction(function () use ($row, $categoryId, $userId) {
            $product = Product::where('category_id', $categoryId)
                ->whereRaw('LOWER(product_name) = ?', [mb_strtolower($row['product_name'])])
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($product) {
                $product->price = (int) $row['price'];

                if ($row['description'] !== null) {
                    $product->description = $row['description'];
                }

                if ($row['status'] !== null) {
                    $product->status = $row['status'];
                }

                if ($row['weight_gram'] !== null) {
                    $product->weight_gram = (int) $row['weight_gram'];
                }

                if (! $product->isDirty()) {
                    return 'unchanged';
                }

                $product->modified_by = $userId;
                $product->save();

                return 'updated';
            }

            $product = new Product([
                'category_id' => $categoryId,
                'product_name' => $row['product_name'],
                'description' => $row['description'],
                'price' => (int) $row['price'],
                'status' => $row['status'] ?? Product::STATUS_AVAILABLE,
                'is_active' => true,
            ]);

            if ($row['weight_gram'] !== null) {
                $product->weight_gram = (int) $row['weight_gram'];
            }

            $product->forceFill(['created_by' => $userId, 'modified_by' => $userId])->save();

            $stock = (int) ($row['stock'] ?? 0);

            if ($stock > 0) {
                $this->inventory->add($product, $stock, 'in', 'Imported stock');
            }

            return 'created';
        });
    }

    private function detectDelimiter(SplFileObject $file): string
    {
        $first = $file->fgets();
        $file->rewind();

        if (trim($first) === '') {
            throw new DomainException('The file is empty.');
        }

        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);

        $counts = [
            ',' => substr_count($first, ','),
            ';' => substr_count($first, ';'),
            "\t" => substr_count($first, "\t"),
        ];

        arsort($counts);

        return array_key_first($counts);
    }

    private function readHeader(SplFileObject $file, string $delimiter): array
    {
        $cells = $file->fgetcsv($delimiter, '"', '');

        if (! is_array($cells) || $this->isBlank($cells)) {
            throw new DomainException('The file is empty.');
        }

        $known = array_merge(self::REQUIRED_COLUMNS, self::OPTIONAL_COLUMNS);
        $map = [];
        $names = [];

        foreach ($cells as $index => $cell) {
            $cell = $this->toUtf8((string) $cell);
            $cell = preg_replace('/^\xEF\xBB\xBF/', '', $cell);
            $name = str_replace([' ', '-'], '_', mb_strtolower(trim($cell)));

            if ($name === '') {
                continue;
            }

            $names[] = $name;

            if (in_array($name, $known, true)) {
                $map[$index] = $name;
            }
        }

        if (count($names) !== count(array_unique($names))) {
            throw new DomainException('The header has a duplicate column name.');
        }

        $missing = array_diff(self::REQUIRED_COLUMNS, $map);

        if ($missing !== []) {
            throw new DomainException('Missing required column(s): ' . implode(', ', $missing) . '. Download the template to see the expected header.');
        }

        return ['map' => $map, 'width' => count($cells)];
    }

    private function isBlank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($this->toUtf8((string) $value));

        return $value === '' ? null : $value;
    }

    private function toUtf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }

    private function fail(array &$result, int $line, array $errors): void
    {
        $result['failed_count']++;

        if (count($result['failed']) < self::MAX_STORED_FAILURES) {
            $result['failed'][] = ['line' => $line, 'errors' => array_values($errors)];
        }
    }

    private function rules(): array
    {
        return [
            'product_name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:100'],
            'price' => ['required', 'integer', 'min:0', 'max:2000000000'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'status' => ['nullable', Rule::in([Product::STATUS_AVAILABLE, Product::STATUS_UNAVAILABLE])],
            'description' => ['nullable', 'string', 'max:2000'],
            'weight_gram' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    private function messages(): array
    {
        return [
            'product_name.required' => 'Product name is required.',
            'product_name.max' => 'Product name cannot be longer than 150 characters.',
            'category.required' => 'Category is required.',
            'category.max' => 'Category cannot be longer than 100 characters.',
            'price.required' => 'Price is required.',
            'price.integer' => 'Price must be a whole number in rupiah, without dots or commas.',
            'price.min' => 'Price cannot be negative.',
            'price.max' => 'Price is too large.',
            'stock.integer' => 'Stock must be a whole number.',
            'stock.min' => 'Stock cannot be negative.',
            'stock.max' => 'Stock cannot be more than 100000.',
            'status.in' => 'Status must be "available" or "unavailable".',
            'description.max' => 'Description cannot be longer than 2000 characters.',
            'weight_gram.integer' => 'Weight must be a whole number of grams.',
            'weight_gram.min' => 'Weight must be at least 1 gram.',
            'weight_gram.max' => 'Weight is too large.',
        ];
    }

    private function attributes(): array
    {
        return [
            'product_name' => 'product name',
            'weight_gram' => 'weight',
        ];
    }

    public function markQueued(string $id, ?int $userId, string $filename): void
    {
        Cache::put($this->key($id), [
            'id' => $id,
            'user_id' => $userId,
            'filename' => $filename,
            'state' => 'queued',
            'message' => null,
            'total' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'failed_count' => 0,
            'failed' => [],
            'queued_at' => now()->toDateTimeString(),
            'finished_at' => null,
        ], now()->addDay());
    }

    public function markProcessing(string $id): void
    {
        $this->put($id, ['state' => 'processing']);
    }

    public function markDone(string $id, array $result): void
    {
        $this->put($id, $result + ['state' => 'done', 'finished_at' => now()->toDateTimeString()]);
    }

    public function markFailed(string $id, string $message): void
    {
        $this->put($id, ['state' => 'failed', 'message' => $message, 'finished_at' => now()->toDateTimeString()]);
    }

    public function status(string $id): ?array
    {
        return Cache::get($this->key($id));
    }

    private function put(string $id, array $data): void
    {
        Cache::put($this->key($id), array_merge($this->status($id) ?? ['id' => $id], $data), now()->addDay());
    }

    private function key(string $id): string
    {
        return 'product-import:' . $id;
    }
}
