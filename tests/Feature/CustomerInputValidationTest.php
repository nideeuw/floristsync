<?php

namespace Tests\Feature;

use App\Http\Requests\Customer\RegisterRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MidtransService;
use Database\Seeders\RolesMenusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Mockery\MockInterface;
use Tests\TestCase;

class CustomerInputValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Product $product;

    private Product $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesMenusSeeder::class);

        $this->member = User::factory()->create([
            'role_id' => Role::where('role_name', Role::MEMBER)->value('id'),
            'is_active' => true,
        ]);

        $category = Category::factory()->create();

        $this->product = Product::factory()->create([
            'category_id' => $category->id,
            'product_name' => 'Rose Bouquet',
            'price' => 100000,
            'stock' => 20,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]);

        $this->otherProduct = Product::factory()->create([
            'category_id' => $category->id,
            'product_name' => 'Tulip Bouquet',
            'price' => 90000,
            'stock' => 20,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]);

        $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldReceive('createSnapToken')->andReturn('snap-token-test')->byDefault();
            $mock->shouldReceive('cancelInvoice')->andReturnNull()->byDefault();
            $mock->shouldReceive('getStatus')->andReturn(null)->byDefault();
        });
    }

    private function addToCart(?Product $product = null): void
    {
        $this->actingAs($this->member)
            ->post(route('cart.add', $product ?? $this->product), ['qty' => 1])
            ->assertRedirect();
    }

    private function checkoutPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Member Customer',
            'phone' => '081234567890',
            'fulfillment' => 'pickup',
            'selected' => [$this->product->id],
        ], $overrides);
    }

    // ------------------------------------------------------------------
    // Phone validation (checkout + profile)
    // ------------------------------------------------------------------

    public function test_checkout_rejects_invalid_phone_patterns(): void
    {
        $this->addToCart();

        $invalidPhones = [
            '08123456',           // 8 digits (too short)
            '0812345678901234',   // 16 digits (too long)
            '0812-3456-7890',     // dashes
            '0812 3456 7890',     // spaces
            '0812abc67890',       // letters
            '08123456+789',       // + not at start
        ];

        foreach ($invalidPhones as $phone) {
            $this->actingAs($this->member)
                ->post(route('checkout.store'), $this->checkoutPayload(['phone' => $phone]))
                ->assertSessionHasErrors('phone');
        }

        $this->assertSame(0, Transaction::where('user_id', $this->member->id)->count());
    }

    public function test_checkout_accepts_valid_phone_boundaries(): void
    {
        $this->addToCart($this->product);
        $this->actingAs($this->member)
            ->post(route('checkout.store'), $this->checkoutPayload(['phone' => '081234567'])) // 9 digits
            ->assertSessionHasNoErrors()
            ->assertStatus(303);

        $this->addToCart($this->otherProduct);
        $this->actingAs($this->member)
            ->post(route('checkout.store'), $this->checkoutPayload([
                'phone' => '+628123456789012', // + and 15 digits
                'selected' => [$this->otherProduct->id],
            ]))
            ->assertSessionHasNoErrors()
            ->assertStatus(303);
    }

    public function test_profile_rejects_invalid_phone_patterns_and_accepts_valid_ones(): void
    {
        foreach (['08123456', '0812345678901234', '0812-3456-7890', '0812 3456 7890', 'abc1234567'] as $bad) {
            $this->actingAs($this->member)
                ->patch('/profile', [
                    'name' => $this->member->name,
                    'email' => $this->member->email,
                    'phone' => $bad,
                ])
                ->assertSessionHasErrors('phone');
        }

        $this->actingAs($this->member)
            ->patch('/profile', [
                'name' => $this->member->name,
                'email' => $this->member->email,
                'phone' => '+628123456789',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('+628123456789', $this->member->fresh()->phone);
    }

    // ------------------------------------------------------------------
    // Checkout selected[] and destination_id validation
    // ------------------------------------------------------------------

    public function test_checkout_rejects_non_array_non_integer_duplicate_and_missing_selected_ids(): void
    {
        $this->addToCart();

        $this->actingAs($this->member)
            ->post(route('checkout.store'), $this->checkoutPayload(['selected' => '1,2']))
            ->assertSessionHasErrors('selected');

        $this->actingAs($this->member)
            ->post(route('checkout.store'), $this->checkoutPayload(['selected' => ['abc']]))
            ->assertSessionHasErrors('selected.0');

        $this->actingAs($this->member)
            ->post(route('checkout.store'), $this->checkoutPayload(['selected' => [$this->product->id, $this->product->id]]))
            ->assertSessionHasErrors('selected.0');

        $this->actingAs($this->member)
            ->post(route('checkout.store'), $this->checkoutPayload(['selected' => [999999]]))
            ->assertSessionHasErrors('selected.0');

        $this->assertSame(0, Transaction::where('user_id', $this->member->id)->count());
    }

    public function test_checkout_rejects_non_positive_destination_id_for_delivery(): void
    {
        $this->addToCart();

        foreach ([0, -10] as $badId) {
            $this->actingAs($this->member)
                ->post(route('checkout.store'), $this->checkoutPayload([
                    'fulfillment' => 'delivery',
                    'address' => 'Jl. Melati No. 1',
                    'destination_id' => $badId,
                    'courier' => 'jne',
                    'service' => 'REG',
                ]))
                ->assertSessionHasErrors('destination_id');
        }
    }

    // ------------------------------------------------------------------
    // Shipping API validation (JSON 422)
    // ------------------------------------------------------------------

    public function test_shipping_destinations_rejects_missing_short_or_overlong_query(): void
    {
        $this->actingAs($this->member)
            ->get('/api/shipping/destinations')
            ->assertStatus(422)
            ->assertJsonValidationErrors('q');

        $this->actingAs($this->member)
            ->get('/api/shipping/destinations?q=ab')
            ->assertStatus(422)
            ->assertJsonValidationErrors('q');

        $this->actingAs($this->member)
            ->get('/api/shipping/destinations?q='.str_repeat('a', 61))
            ->assertStatus(422)
            ->assertJsonValidationErrors('q');
    }

    public function test_shipping_cost_rejects_invalid_destination_courier_items_and_qty(): void
    {
        $base = fn (array $override = []) => array_merge([
            'destination_id' => 123,
            'courier' => 'jne',
            'items' => [['product_id' => $this->product->id, 'qty' => 1]],
        ], $override);

        // destination_id < 1 or non-integer
        foreach ([0, -5, 'abc'] as $badDest) {
            $this->actingAs($this->member)
                ->post('/api/shipping/cost', $base(['destination_id' => $badDest]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('destination_id');
        }

        // invalid courier
        $this->actingAs($this->member)
            ->post('/api/shipping/cost', $base(['courier' => 'dhl']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('courier');

        // empty or non-array items
        foreach ([null, [], 'invalid'] as $badItems) {
            $this->actingAs($this->member)
                ->post('/api/shipping/cost', $base(['items' => $badItems]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('items');
        }

        // non-integer or non-existent product_id
        $this->actingAs($this->member)
            ->post('/api/shipping/cost', $base(['items' => [['product_id' => 'abc', 'qty' => 1]]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.product_id');

        $this->actingAs($this->member)
            ->post('/api/shipping/cost', $base(['items' => [['product_id' => 999999, 'qty' => 1]]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.product_id');

        // duplicate product_id
        $this->actingAs($this->member)
            ->post('/api/shipping/cost', $base([
                'items' => [
                    ['product_id' => $this->product->id, 'qty' => 1],
                    ['product_id' => $this->product->id, 'qty' => 2],
                ],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.product_id');

        // qty below 1, above max (99), or non-integer
        foreach ([0, -1, 100, 'abc'] as $badQty) {
            $this->actingAs($this->member)
                ->post('/api/shipping/cost', $base(['items' => [['product_id' => $this->product->id, 'qty' => $badQty]]]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('items.0.qty');
        }
    }

    // ------------------------------------------------------------------
    // Cart validation
    // ------------------------------------------------------------------

    public function test_cart_add_and_update_reject_invalid_quantities(): void
    {
        foreach ([0, -1, 100, 'abc'] as $badAddQty) {
            $this->actingAs($this->member)
                ->post(route('cart.add', $this->product), ['qty' => $badAddQty])
                ->assertSessionHasErrors('qty');
        }

        $this->addToCart();

        foreach ([-1, 100, 'abc'] as $badUpdateQty) {
            $this->actingAs($this->member)
                ->patch(route('cart.update', $this->product), ['qty' => $badUpdateQty])
                ->assertSessionHasErrors('qty');
        }

        $this->actingAs($this->member)
            ->patch(route('cart.update', $this->product), [])
            ->assertSessionHasErrors('qty');
    }

    // ------------------------------------------------------------------
    // Registration & Password Reset FormRequests
    // ------------------------------------------------------------------

    public function test_registration_rejects_malformed_or_uppercase_emails_and_accepts_test_domains_without_dns(): void
    {
        Mail::fake();

        foreach (['not-an-email', 'user@', '@example.com', 'UPPER@example.com'] as $badEmail) {
            $this->post('/register', [
                'name' => 'Member',
                'email' => $badEmail,
                'password' => 'Flower2026',
                'password_confirmation' => 'Flower2026',
            ])->assertSessionHasErrors('email');
        }

        // .test TLD has no DNS records, confirming DNS check is skipped during testing.
        $this->post('/register', [
            'name' => 'Member',
            'email' => 'no-dns-needed@floristsync.test',
            'password' => 'Flower2026',
            'password_confirmation' => 'Flower2026',
        ])->assertSessionHasNoErrors()->assertRedirect(route('register.verify'));
    }

    public function test_register_request_enables_dns_check_only_outside_testing(): void
    {
        $testingRules = (new RegisterRequest())->rules()['email'];
        $this->assertContains('email:rfc', $testingRules);
        $this->assertNotContains('email:rfc,dns', $testingRules);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $prodRules = (new RegisterRequest())->rules()['email'];
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertContains('email:rfc,dns', $prodRules);
        $this->assertNotContains('email:rfc', $prodRules);
    }

    public function test_reset_password_rejects_missing_fields_bad_email_and_weak_or_mismatched_password(): void
    {
        $token = Password::createToken($this->member);

        $this->post('/reset-password', [
            'token' => '',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
        ])->assertSessionHasErrors(['token', 'email', 'password']);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $this->member->email,
            'password' => 'abcdefghij', // missing number
            'password_confirmation' => 'abcdefghij',
        ])->assertSessionHasErrors('password');

        $this->assertStringContainsString('at least one number', session('errors')->first('password'));
    }
}
