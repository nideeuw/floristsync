<?php

namespace App\Jobs;

use App\Services\ProductImportService;
use DomainException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportProductsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 30, 60, 120];

    public int $timeout = 300;

    public bool $failOnTimeout = true;

    /**
     * @param  string  $path  Path on the local disk, e.g. imports/{id}.csv
     */
    public function __construct(
        public string $importId,
        public string $path,
        public ?int $userId = null,
    ) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('product-import'))->releaseAfter(30)->expireAfter(900)];
    }

    public function handle(ProductImportService $service): void
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($this->path)) {
            $service->markFailed($this->importId, 'The uploaded file is no longer available. Please upload it again.');

            return;
        }

        $service->markProcessing($this->importId);

        try {
            $result = $service->import($disk->path($this->path), $this->userId);
        } catch (DomainException $e) {
            $service->markFailed($this->importId, $e->getMessage());
            $disk->delete($this->path);

            return;
        }

        $service->markDone($this->importId, $result);
        $disk->delete($this->path);
    }

    public function failed(Throwable $exception): void
    {
        report($exception);

        app(ProductImportService::class)->markFailed(
            $this->importId,
            'The import stopped unexpectedly. Rows saved before the error are kept. Upload the file again to finish: nothing is duplicated.'
        );

        Storage::disk('local')->delete($this->path);
    }
}
