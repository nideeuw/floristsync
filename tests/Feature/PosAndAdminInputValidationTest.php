<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\ShiftService;
use App\Services\TransactionService;
use Database\Seeders\RolesMenusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class PosAndAdminInputValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private User $member;

    private User $adminOrder;

    private User $adminInventory;

    private User $owner;

    private Product $product;

    private Product $inactiveProduct;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesMenusSeeder::class);

        $this->cashier = $this->makeUser(Role::CASHIER);
        $this->member = $this->makeUser(Role::MEMBER);
        $this->adminOrder = $this->makeUser(Role::ADMIN_ORDER);
        $this->adminInventory = $this->makeUser(Role::ADMIN_INVENTORY);
        $this->owner = $this->makeUser(Role::OWNER);

        $this->category = Category::factory()->create(['is_active' => true]);

        $this->product = Product::factory()->create([
            'category_id' => $this->category->id,
            'product_name' => 'Rose Bouquet',
            'price' => 50000,
            'stock' => 20,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]);

        $this->inactiveProduct = Product::factory()->create([
            'category_id' => $this->category->id,
            'product_name' => 'Archived Orchid',
            'price' => 75000,
            'stock' => 10,
            'status' => Product::STATUS_UNAVAILABLE,
            'is_active' => false,
        ]);
    }

    private function makeUser(string $roleName, bool $active = true): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('id'),
            'is_active' => $active,
        ]);
    }

    private function posPayload(array $overrides = []): array
    {
        return array_merge([
            'items' => [['product_id' => $this->product->id, 'qty' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 50000,
        ], $overrides);
    }

    private function makeOnlineOrder(string $status = Transaction::PROCESSING, bool $delivery = true): Transaction
    {
        $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldReceive('createSnapToken')->andReturn('snap-token-test');
            $mock->shouldReceive('cancelInvoice')->andReturnNull();
        });

        $tx = app(TransactionService::class)->createOnlineTransaction(
            [['product_id' => $this->product->id, 'qty' => 1]],
            ['name' => 'Member', 'phone' => '081234567890', 'email' => 'member@example.test'],
            ['method' => 'pickup'],
            $this->member->id,
        );

        $attrs = ['status' => $status];
        if ($delivery) {
            $attrs['courier'] = 'jne';
            $attrs['shipping_address'] = "Member (081234567890)\nJl. Mawar 1";
        }

        $tx->update($attrs);

        return $tx->fresh();
    }

    // ------------------------------------------------------------------
    // POS Transaction Store (JSON 422) & Alias Removal
    // ------------------------------------------------------------------

    public function test_pos_store_rejects_invalid_items_payment_paid_amount_and_notes(): void
    {
        $cases = [
            ['items' => [], 'errorKey' => 'items'],
            ['items' => 'not-an-array', 'errorKey' => 'items'],
            ['items' => [['product_id' => 'abc', 'qty' => 1]], 'errorKey' => 'items.0.product_id'],
            ['items' => [['product_id' => 999999, 'qty' => 1]], 'errorKey' => 'items.0.product_id'],
            [
                'items' => [
                    ['product_id' => $this->product->id, 'qty' => 1],
                    ['product_id' => $this->product->id, 'qty' => 2],
                ],
                'errorKey' => 'items.0.product_id',
            ],
            ['items' => [['product_id' => $this->product->id, 'qty' => 0]], 'errorKey' => 'items.0.qty'],
            ['items' => [['product_id' => $this->product->id, 'qty' => 1000]], 'errorKey' => 'items.0.qty'],
            ['payment_method' => 'bank_transfer', 'errorKey' => 'payment_method'],
            ['paid_amount' => -1, 'errorKey' => 'paid_amount'],
            ['paid_amount' => 100_000_001, 'errorKey' => 'paid_amount'],
            ['notes' => str_repeat('a', 501), 'errorKey' => 'notes'],
        ];

        foreach ($cases as $case) {
            $errorKey = $case['errorKey'];
            unset($case['errorKey']);

            $this->actingAs($this->cashier)
                ->postJson('/api/pos/transactions', $this->posPayload($case))
                ->assertStatus(422)
                ->assertJsonValidationErrors($errorKey);
        }
    }

    public function test_pos_store_rejects_nonexistent_non_member_and_inactive_user_id_with_json_422(): void
    {
        $inactiveMember = $this->makeUser(Role::MEMBER, false);

        foreach ([999999, $this->owner->id, $this->cashier->id, $inactiveMember->id] as $badUserId) {
            $this->actingAs($this->cashier)
                ->postJson('/api/pos/transactions', $this->posPayload(['user_id' => $badUserId]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('user_id')
                ->assertJson(['message' => 'The selected customer must be a member.']);
        }
    }

    public function test_pos_store_ignores_removed_member_id_and_note_aliases(): void
    {
        app(ShiftService::class)->open($this->cashier);

        $response = $this->actingAs($this->cashier)
            ->postJson('/api/pos/transactions', $this->posPayload([
                'member_id' => $this->member->id,
                'note' => 'Legacy alias note',
            ]))
            ->assertStatus(201);

        $tx = Transaction::findOrFail($response->json('data.id'));
        $this->assertNull($tx->user_id);
        $this->assertNull($tx->notes);
    }

    // ------------------------------------------------------------------
    // POS Shift Opening Cash, Close Shift & Cancel
    // ------------------------------------------------------------------

    public function test_pos_opening_cash_and_close_shift_reject_negative_non_integer_and_over_max(): void
    {
        app(ShiftService::class)->open($this->cashier, 0);

        foreach ([-1, 100_000_001, 'abc'] as $badAmount) {
            $this->actingAs($this->cashier)
                ->postJson('/api/pos/shift/opening-cash', ['opening_cash' => $badAmount])
                ->assertStatus(422)
                ->assertJsonValidationErrors('opening_cash');

            $this->actingAs($this->cashier)
                ->post(route('cashier.shift.opening-cash'), ['opening_cash' => $badAmount])
                ->assertSessionHasErrors('opening_cash');

            $this->actingAs($this->cashier)
                ->postJson('/api/pos/shift/close', ['closing_cash_counted' => $badAmount])
                ->assertStatus(422)
                ->assertJsonValidationErrors('closing_cash_counted');

            $this->actingAs($this->cashier)
                ->post(route('cashier.shift.close'), ['closing_cash_counted' => $badAmount])
                ->assertSessionHasErrors('closing_cash_counted');
        }

        $this->assertTrue(app(ShiftService::class)->current($this->cashier)->isOpen());
    }

    public function test_pos_cancel_rejects_missing_overlong_reason_and_invalid_refund_method(): void
    {
        $tx = Transaction::create([
            'cashier_id' => $this->cashier->id,
            'transaction_type' => Transaction::TYPE_POS,
            'status' => Transaction::COMPLETED,
            'total' => 50000,
            'created_on' => now(),
        ]);

        $this->actingAs($this->cashier)
            ->post(route('cashier.cancel.store', $tx), ['refund_method' => 'cash'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->cashier)
            ->post(route('cashier.cancel.store', $tx), ['reason' => str_repeat('r', 256), 'refund_method' => 'cash'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->cashier)
            ->post(route('cashier.cancel.store', $tx), ['reason' => 'Valid reason', 'refund_method' => 'voucher'])
            ->assertSessionHasErrors('refund_method');
    }

    // ------------------------------------------------------------------
    // Admin Product Price Limit
    // ------------------------------------------------------------------

    public function test_admin_product_rejects_negative_and_over_max_price_and_accepts_max_boundary(): void
    {
        $base = [
            'category_id' => $this->category->id,
            'product_name' => 'Luxury Arrangement',
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => 1,
        ];

        foreach ([-1, 100_000_001, 'abc'] as $badPrice) {
            $this->actingAs($this->adminInventory)
                ->post(route('admin.products.store'), array_merge($base, ['price' => $badPrice]))
                ->assertSessionHasErrors('price');

            $this->actingAs($this->adminInventory)
                ->put(route('admin.products.update', $this->product), array_merge($base, ['price' => $badPrice]))
                ->assertSessionHasErrors('price');
        }

        $this->actingAs($this->adminInventory)
            ->post(route('admin.products.store'), array_merge($base, ['price' => 100_000_000]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));
    }

    // ------------------------------------------------------------------
    // Admin Order Status & Tracking Number
    // ------------------------------------------------------------------

    public function test_admin_order_rejects_invalid_status_and_invalid_tracking_numbers(): void
    {
        $order = $this->makeOnlineOrder(Transaction::PROCESSING, delivery: true);

        $this->actingAs($this->adminOrder)
            ->patch(route('admin.orders.status', $order), ['status' => Transaction::COMPLETED])
            ->assertSessionHasErrors('status');

        foreach (['', 'JNE 12345', 'JNE_12345', 'JNE/12345', 'JNE@123', str_repeat('A', 51)] as $badTracking) {
            $this->actingAs($this->adminOrder)
                ->patch(route('admin.orders.tracking', $order), ['tracking_number' => $badTracking])
                ->assertSessionHasErrors('tracking_number');
        }

        // Valid letters, digits, and dashes
        $this->actingAs($this->adminOrder)
            ->patch(route('admin.orders.tracking', $order), ['tracking_number' => 'JNE-2026-AB12'])
            ->assertSessionHasNoErrors();

        $this->assertSame('JNE-2026-AB12', $order->fresh()->tracking_number);

        // POS transactions return 404 from FormRequest guard
        $posTx = Transaction::create([
            'cashier_id' => $this->cashier->id,
            'transaction_type' => Transaction::TYPE_POS,
            'status' => Transaction::COMPLETED,
            'total' => 50000,
        ]);

        $this->actingAs($this->adminOrder)
            ->patch(route('admin.orders.tracking', $posTx), ['tracking_number' => 'JNE-123'])
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Admin Staff Management
    // ------------------------------------------------------------------

    public function test_admin_staff_rejects_invalid_filters_store_and_update_inputs(): void
    {
        $memberRoleId = Role::where('role_name', Role::MEMBER)->value('id');
        $cashierRoleId = Role::where('role_name', Role::CASHIER)->value('id');

        // Index filters
        $this->actingAs($this->owner)
            ->get(route('admin.staff.index', ['q' => str_repeat('a', 101)]))
            ->assertSessionHasErrors('q');

        $this->actingAs($this->owner)
            ->get(route('admin.staff.index', ['role_id' => $memberRoleId]))
            ->assertSessionHasErrors('role_id');

        $this->actingAs($this->owner)
            ->get(route('admin.staff.index', ['status' => 'deleted']))
            ->assertSessionHasErrors('status');

        // Store (with password confirmed in session)
        $this->actingAs($this->owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.staff.store'), [
                'name' => '',
                'email' => $this->cashier->email,
                'phone' => str_repeat('1', 31),
                'role_id' => $memberRoleId,
                'password' => 'short',
                'password_confirmation' => 'mismatch',
            ])
            ->assertSessionHasErrors(['name', 'email', 'phone', 'role_id', 'password']);

        // Update
        $this->actingAs($this->owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('admin.staff.update', $this->cashier), [
                'name' => 'Updated Cashier',
                'email' => $this->adminOrder->email, // duplicate
                'role_id' => $memberRoleId, // non-staff role
                'is_active' => 'not-a-bool',
            ])
            ->assertSessionHasErrors(['email', 'role_id', 'is_active']);

        // Valid update succeeds
        $this->actingAs($this->owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('admin.staff.update', $this->cashier), [
                'name' => 'Updated Cashier',
                'email' => $this->cashier->email,
                'role_id' => $cashierRoleId,
                'is_active' => 1,
            ])
            ->assertSessionHasNoErrors();

        // Non-staff user returns 404
        $this->actingAs($this->owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('admin.staff.update', $this->member), [
                'name' => 'Member',
                'email' => $this->member->email,
                'role_id' => $cashierRoleId,
                'is_active' => 1,
            ])
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Admin Restock & Stock Adjustment
    // ------------------------------------------------------------------

    public function test_admin_restock_and_stock_adjustment_reject_invalid_inputs(): void
    {
        // Restock: inactive product, out-of-range quantity, overlong notes
        $this->actingAs($this->adminInventory)
            ->post(route('admin.stock.restock.store'), [
                'product_id' => $this->inactiveProduct->id,
                'quantity' => 0,
                'notes' => str_repeat('n', 201),
            ])
            ->assertSessionHasErrors(['product_id', 'quantity', 'notes']);

        $this->actingAs($this->adminInventory)
            ->post(route('admin.stock.restock.store'), [
                'product_id' => $this->product->id,
                'quantity' => 100001,
            ])
            ->assertSessionHasErrors('quantity');

        // Stock adjustment: zero change, out-of-range change, missing/invalid reason for negative change, missing/overlong notes
        $this->actingAs($this->adminInventory)
            ->post(route('admin.stock.adjust.store'), [
                'product_id' => $this->inactiveProduct->id,
                'change' => 0,
                'notes' => '',
            ])
            ->assertSessionHasErrors(['product_id', 'change', 'notes']);

        $this->actingAs($this->adminInventory)
            ->post(route('admin.stock.adjust.store'), [
                'product_id' => $this->product->id,
                'change' => -5,
                'reason' => 'invalid_reason',
                'notes' => str_repeat('n', 201),
            ])
            ->assertSessionHasErrors(['reason', 'notes']);

        $this->actingAs($this->adminInventory)
            ->post(route('admin.stock.adjust.store'), [
                'product_id' => $this->product->id,
                'change' => -100001,
                'reason' => 'damaged',
                'notes' => 'Broken stems',
            ])
            ->assertSessionHasErrors('change');
    }
}
