<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Services\InventoryService;
use App\Services\ShiftService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class QualityFixesTest extends TestCase
{
    use InteractsWithSeededRoles, RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndMenus();

        $category = Category::create(['category_name' => 'Roses', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Red Rose',
            'price' => 45000,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]);
        app(InventoryService::class)->add($this->product, 10);
    }

    public function test_stock_can_be_removed_from_the_product_page_with_a_reason(): void
    {
        $this->actingAsRole(Role::ADMIN_INVENTORY);

        $this->patch(route('admin.products.stock', $this->product), ['change' => -2])
            ->assertSessionHasErrors('reason');

        $this->patch(route('admin.products.stock', $this->product), ['change' => -2, 'reason' => 'wilted'])
            ->assertSessionHas('success');

        $this->assertSame(8, $this->product->fresh()->stock);
    }

    public function test_receipt_shows_the_stored_cash_and_ignores_the_url(): void
    {
        $cashier = $this->userForRole(Role::CASHIER);
        app(ShiftService::class)->open($cashier, 0);

        $sale = app(TransactionService::class)->createPosTransaction(
            [['product_id' => $this->product->id, 'qty' => 1]], $cashier->id, 'cash', 50000
        );

        $this->assertSame(50000, (int) $sale->payment->cash_received);

        $this->actingAs($cashier)
            ->get(route('cashier.receipt', ['transaction' => $sale, 'paid' => 999999]))
            ->assertSeeText('Rp 50.000')
            ->assertDontSeeText('999.999');
    }

    public function test_changing_the_opening_cash_is_recorded(): void
    {
        $cashier = $this->userForRole(Role::CASHIER);
        app(ShiftService::class)->open($cashier, 100000);

        $this->actingAs($cashier)->postJson('/api/pos/shift/opening-cash', ['opening_cash' => 50000])->assertOk();

        $this->assertSame(1, AuditLog::where('action', 'shift.opening_cash_changed')->count());
    }

    public function test_odd_filters_do_not_break_pages(): void
    {
        $this->get('/catalog?category=abc')->assertOk();
        $this->get('/catalog?q[]=x')->assertOk();

        $this->actingAsRole(Role::ADMIN_INVENTORY);
        $this->get('/admin/products?category=abc&status[]=x')->assertOk();
        $this->get('/admin/stock?category=abc')->assertOk();
        $this->get('/admin/stock/history?product=abc&date_from=abc&date_to=2026-99-99')->assertOk();
    }

    public function test_missing_record_page_hides_the_class_name(): void
    {
        $this->get('/products/999999')->assertNotFound()->assertDontSee('No query results');
    }

    public function test_public_product_api_hides_internal_columns(): void
    {
        $this->getJson('/api/products')->assertOk()->assertJsonMissingPath('data.0.created_by');
        $this->getJson("/api/products/{$this->product->id}")->assertOk()->assertJsonMissingPath('data.modified_by');
    }

    public function test_member_list_needs_a_search_term_and_has_no_email(): void
    {
        $member = $this->userForRole(Role::MEMBER);
        $this->actingAsRole(Role::CASHIER);

        $this->getJson('/api/pos/members')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/pos/members?q={$member->id}")->assertOk()->assertJsonMissingPath('data.0.email');
    }

    public function test_password_confirmation_is_rate_limited(): void
    {
        $this->actingAsRole(Role::OWNER);

        foreach (range(1, 6) as $attempt) {
            $this->postJson('/confirm-password', ['password' => 'wrong'])->assertStatus(422);
        }

        $this->postJson('/confirm-password', ['password' => 'wrong'])->assertStatus(429);
    }

    public function test_production_seeding_does_not_use_a_known_password(): void
    {
        \App\Models\User::where('email', 'owner@floristsync.test')->delete();
        $this->app['env'] = 'production';

        $this->app->make(\Database\Seeders\RolesMenusSeeder::class)->run();

        $owner = \App\Models\User::where('email', 'owner@floristsync.test')->firstOrFail();
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('password', $owner->password));
        $this->app['env'] = 'testing';
    }
}
