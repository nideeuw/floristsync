<?php

namespace Tests\Feature;

use App\Exports\ReportExport;
use App\Exports\SalesCsvExport;
use App\Models\Role;
use App\Models\User;
use App\Services\ReportService;
use Database\Seeders\RolesMenusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SalesCsvExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesMenusSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $role)->value('id'),
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function formulaStarters(): array
    {
        return [
            'equals (hyperlink)' => ['=HYPERLINK("http://x","y")'],
            'plus' => ['+1+1'],
            'minus' => ['-2+3'],
            'at sign' => ['@SUM(1+1)'],
            'tab' => ["\t=1+1"],
            'carriage return' => ["\r=1+1"],
        ];
    }

    #[DataProvider('formulaStarters')]
    public function test_csv_cells_starting_with_a_formula_character_are_neutralized(string $text): void
    {
        $row = (object) ['product_name' => $text, 'category_name' => 'Roses', 'total_qty' => 3, 'total_revenue' => 150000];

        $cells = SalesCsvExport::cells(ReportService::columns('products'), $row);

        $this->assertSame("'".$text, $cells[0]);
        $this->assertSame(ReportExport::neutralize($text), $cells[0]);
        $this->assertSame('Roses', $cells[1]);
    }

    public function test_numbers_are_not_touched_and_normal_text_is_unchanged(): void
    {
        $row = (object) ['product_name' => 'Pink Peony', 'category_name' => 'Roses', 'total_qty' => 3, 'total_revenue' => -500];

        $cells = SalesCsvExport::cells(ReportService::columns('products'), $row);

        $this->assertSame(['Pink Peony', 'Roses', 3, -500], $cells);
    }

    public function test_written_csv_line_keeps_the_apostrophe(): void
    {
        $row = (object) ['product_name' => '=HYPERLINK("http://x","y")', 'category_name' => '@x', 'total_qty' => 1, 'total_revenue' => 10];

        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, SalesCsvExport::cells(ReportService::columns('products'), $row), ',', '"', '');
        rewind($handle);
        $line = stream_get_contents($handle);
        fclose($handle);

        $this->assertStringContainsString("'=HYPERLINK(", $line);
        $this->assertStringContainsString("'@x", $line);
        $this->assertStringNotContainsString(',=HYPERLINK', $line);
    }

    public function test_owner_downloads_the_sales_csv_with_header_and_rows(): void
    {
        DB::table('transactions')->insert([
            'transaction_type' => 'pos',
            'status' => 'completed',
            'total' => 150000,
            'is_active' => true,
            'created_on' => now(),
            'modified_on' => now(),
        ]);

        $response = $this->actingAs($this->userWithRole(Role::OWNER))
            ->get(route('admin.reports.export.csv'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.csv', $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $lines = explode("\n", trim(substr($content, 3)));

        $this->assertSame('Date,Orders,POS,Online,Shipping,Total', $lines[0]);
        $this->assertSame(now()->toDateString().',1,150000,0,0,150000', $lines[1]);
    }

    public function test_export_with_no_data_returns_only_the_header(): void
    {
        $response = $this->actingAs($this->userWithRole(Role::OWNER))
            ->get(route('admin.reports.export.csv'));

        $lines = explode("\n", trim(substr($response->streamedContent(), 3)));

        $this->assertSame(['Date,Orders,POS,Online,Shipping,Total'], $lines);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->userWithRole(Role::OWNER))
            ->from(route('admin.reports'))
            ->get(route('admin.reports.export.csv', ['type' => 'drone']))
            ->assertSessionHasErrors('type');
    }

    public function test_only_roles_with_the_reports_permission_can_export(): void
    {
        $this->actingAs($this->userWithRole(Role::ADMIN_INVENTORY))
            ->get(route('admin.reports.export.csv'))->assertForbidden();

        $this->actingAs($this->userWithRole(Role::MEMBER))
            ->get(route('admin.reports.export.csv'))->assertForbidden();
    }
}
