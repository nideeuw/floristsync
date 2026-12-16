<?php

namespace Tests\Feature;

use App\Jobs\ImportProductsJob;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Stock;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ProductImportService;
use Database\Seeders\RolesMenusSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesMenusSeeder::class);

        Category::factory()->create(['category_name' => 'Roses', 'is_active' => true]);
        Category::factory()->create(['category_name' => 'Tulips', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function csvFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function service(): ProductImportService
    {
        return app(ProductImportService::class);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $role)->value('id'),
            'is_active' => true,
        ]);
    }

    private function stockOf(string $name): int
    {
        return app(InventoryService::class)->currentStock(Product::where('product_name', $name)->value('id'));
    }

    public function test_valid_file_creates_products_with_stock(): void
    {
        $csv = "product_name,category,price,stock,status,description\n"
            . "Red Rose,Roses,50000,5,available,Fresh roses\n"
            . "White Tulip,tulips,75000,0,unavailable,\n";

        $result = $this->service()->import($this->csvFile($csv));

        $this->assertSame(2, $result['total']);
        $this->assertSame(2, $result['created']);
        $this->assertSame(0, $result['failed_count']);

        $rose = Product::where('product_name', 'Red Rose')->firstOrFail();
        $this->assertSame(50000, (int) $rose->price);
        $this->assertSame('available', $rose->status);
        $this->assertTrue($rose->is_active);
        $this->assertSame(5, $this->stockOf('Red Rose'));

        $tulip = Product::where('product_name', 'White Tulip')->firstOrFail();
        $this->assertSame('unavailable', $tulip->status);
        $this->assertSame(0, $this->stockOf('White Tulip'));

        // Only the product with stock > 0 got a stock entry, through InventoryService::add.
        $this->assertSame(1, Stock::count());
    }

    public function test_semicolon_bom_and_windows_1252_text_are_read(): void
    {
        $csv = "\xEF\xBB\xBFproduct_name;category;price;stock\n"
            . "Caf\xE9 Rose;Roses;50000;4\n";

        $result = $this->service()->import($this->csvFile($csv));

        $this->assertSame(1, $result['created']);
        $this->assertSame(4, $this->stockOf("Caf\u{E9} Rose"));
    }

    public function test_bad_rows_are_reported_with_line_numbers_and_good_rows_still_import(): void
    {
        $csv = "product_name,category,price,stock,status,description\n"
            . "Red Rose,Roses,50000,5,available,Fresh\n"          // line 2: ok
            . ",Roses,40000,1,,No name\n"                          // line 3
            . "Pink Rose,Roses,abc,1,,Bad price\n"                 // line 4
            . "Lily,Ghost Category,30000,1,,Unknown category\n"    // line 5
            . "Tulip,Roses,20000,-1,,Negative stock\n"             // line 6
            . "red rose,Roses,60000,2,,Duplicate of line 2\n"      // line 7
            . "Daisy,Roses,10000,1,weird,Bad status\n"             // line 8
            . "Peony,Roses,15000,3,,\n";                           // line 9: ok

        $result = $this->service()->import($this->csvFile($csv));

        $this->assertSame(8, $result['total']);
        $this->assertSame(2, $result['created']);
        $this->assertSame(6, $result['failed_count']);
        $this->assertSame([3, 4, 5, 6, 7, 8], array_column($result['failed'], 'line'));

        $byLine = collect($result['failed'])->keyBy('line');
        $this->assertStringContainsString('Product name is required', $byLine[3]['errors'][0]);
        $this->assertStringContainsString('whole number', $byLine[4]['errors'][0]);
        $this->assertStringContainsString('Ghost Category', $byLine[5]['errors'][0]);
        $this->assertStringContainsString('cannot be negative', $byLine[6]['errors'][0]);
        $this->assertStringContainsString('line 2', $byLine[7]['errors'][0]);
        $this->assertStringContainsString('available', $byLine[8]['errors'][0]);

        $this->assertSame(2, Product::count());
        $this->assertSame(5, $this->stockOf('Red Rose'));
        $this->assertSame(3, $this->stockOf('Peony'));
    }

    public function test_reimporting_the_same_file_changes_nothing(): void
    {
        $csv = "product_name,category,price,stock\n"
            . "Red Rose,Roses,50000,5\n"
            . "White Tulip,Tulips,75000,8\n";

        $first = $this->service()->import($this->csvFile($csv));
        $second = $this->service()->import($this->csvFile($csv));

        $this->assertSame(2, $first['created']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(2, $second['unchanged']);

        $this->assertSame(2, Product::count());
        $this->assertSame(2, Stock::count());
        $this->assertSame(5, $this->stockOf('Red Rose'));
        $this->assertSame(8, $this->stockOf('White Tulip'));
    }

    public function test_reimport_updates_price_but_never_adds_stock_again(): void
    {
        $this->service()->import($this->csvFile("product_name,category,price,stock\nRed Rose,Roses,50000,5\n"));

        $result = $this->service()->import($this->csvFile("product_name,category,price,stock\nRED ROSE,Roses,65000,99\n"));

        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['created']);
        $this->assertSame(1, Product::count());
        $this->assertSame(65000, (int) Product::first()->price);
        $this->assertSame(5, $this->stockOf('Red Rose'));
    }

    public function test_file_without_required_columns_is_refused(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Missing required column(s)');

        $this->service()->import($this->csvFile("name,price\nRed Rose,50000\n"));
    }

    public function test_empty_file_is_refused(): void
    {
        $this->expectException(DomainException::class);

        $this->service()->import($this->csvFile(''));
    }

    public function test_job_has_retries_and_backoff(): void
    {
        $job = new ImportProductsJob('id', 'imports/x.csv', 1);

        $this->assertContains(\Illuminate\Contracts\Queue\ShouldQueue::class, class_implements($job));
        $this->assertGreaterThan(1, $job->tries);
        $this->assertNotEmpty($job->backoff);
    }

    public function test_valid_upload_dispatches_the_job(): void
    {
        Storage::fake('local');
        Queue::fake();

        $file = UploadedFile::fake()->createWithContent('products.csv', "product_name,category,price\nRed Rose,Roses,50000\n");

        $this->actingAs($this->userWithRole(Role::ADMIN_INVENTORY))
            ->post(route('admin.products.import.store'), ['file' => $file])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        Queue::assertPushed(ImportProductsJob::class);
    }

    public function test_upload_runs_end_to_end_and_the_result_page_lists_bad_rows(): void
    {
        Storage::fake('local');
        config(['queue.default' => 'sync']);

        $csv = "product_name,category,price,stock\nRed Rose,Roses,50000,5\nBroken,Roses,abc,1\n";
        $file = UploadedFile::fake()->createWithContent('products.csv', $csv);
        $admin = $this->userWithRole(Role::ADMIN_INVENTORY);

        $response = $this->actingAs($admin)->post(route('admin.products.import.store'), ['file' => $file]);
        $response->assertRedirect();

        $importId = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));

        $status = $this->service()->status($importId);
        $this->assertSame('done', $status['state']);
        $this->assertSame(1, $status['created']);
        $this->assertSame(1, $status['failed_count']);

        $this->assertSame(1, Product::count());
        $this->assertSame(5, $this->stockOf('Red Rose'));

        $this->actingAs($admin)
            ->get(route('admin.products.import.show', $importId))
            ->assertOk()
            ->assertSee('skipped')
            ->assertSee('whole number');

        // The upload is removed after processing.
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_upload_rules_reject_wrong_type_too_big_and_missing_file(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = $this->userWithRole(Role::ADMIN_INVENTORY);

        $this->actingAs($admin)->post(route('admin.products.import.store'), [
            'file' => UploadedFile::fake()->create('products.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('file');

        $this->actingAs($admin)->post(route('admin.products.import.store'), [
            'file' => UploadedFile::fake()->create('big.csv', 3000, 'text/csv'),
        ])->assertSessionHasErrors('file');

        $this->actingAs($admin)->post(route('admin.products.import.store'), [])
            ->assertSessionHasErrors('file');

        Queue::assertNothingPushed();
    }

    public function test_import_pages_follow_the_products_permission(): void
    {
        $this->actingAs($this->userWithRole(Role::ADMIN_INVENTORY))
            ->get(route('admin.products.import'))->assertOk();

        $this->actingAs($this->userWithRole(Role::OWNER))
            ->get(route('admin.products.import'))->assertForbidden();

        $this->actingAs($this->userWithRole(Role::MEMBER))
            ->get(route('admin.products.import'))->assertForbidden();
    }

    public function test_another_user_cannot_open_someone_elses_import_result(): void
    {
        $id = (string) \Illuminate\Support\Str::uuid();
        $owner = $this->userWithRole(Role::ADMIN_INVENTORY);
        $this->service()->markQueued($id, $owner->id, 'x.csv');

        $this->actingAs($this->userWithRole(Role::ADMIN_INVENTORY))
            ->get(route('admin.products.import.show', $id))->assertNotFound();
    }

    public function test_downloaded_template_imports_cleanly_as_it_is(): void
    {
        $admin = $this->userWithRole(Role::ADMIN_INVENTORY);

        $csv = $this->actingAs($admin)->get(route('admin.products.import.template'))->streamedContent();
        $path = $this->csvFile($csv);

        $result = $this->service()->import($path, $admin->id);

        $this->assertSame(0, $result['failed_count']);
        $this->assertSame(2, $result['created']);
        $this->assertNotNull(Product::where('product_name', 'Sample Product 1')->first());
    }
}
