<?php

namespace Tests\Feature\Api;

use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithApiTokens;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class OrdersApiTest extends TestCase
{
    use InteractsWithApiTokens;
    use InteractsWithSeededRoles;
    use RefreshDatabase;

    private const BASE_KEYS = [
        'id', 'order_number', 'type', 'status', 'fulfillment', 'total', 'shipping_cost', 'courier',
        'shipping_service', 'tracking_number', 'delivery_date', 'delivery_slot', 'card_message',
        'shipping', 'created_at',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();
    }

    private function order(User $user, array $attributes = [], bool $withItem = true): Transaction
    {
        $order = Transaction::factory()->processing()->create(['user_id' => $user->id, ...$attributes]);
        Payment::factory()->create(['transaction_id' => $order->id]);

        if ($withItem) {
            TransactionDetail::factory()->create([
                'transaction_id' => $order->id,
                'product_id' => Product::factory()->create()->id,
            ]);
        }

        return $order->fresh();
    }

    // ------------------------------------------------------------------
    // GET /api/v1/my/orders (member)
    // ------------------------------------------------------------------

    public function test_my_orders_list_needs_a_token(): void
    {
        $this->api('GET', '/api/v1/my/orders')->assertUnauthorized();
    }

    public function test_my_orders_list_is_not_for_staff_tokens(): void
    {
        $token = $this->tokenFor($this->userForRole(Role::ADMIN_ORDER));

        $this->api('GET', '/api/v1/my/orders', $token)->assertForbidden();
    }

    public function test_my_orders_list_rejects_bad_input(): void
    {
        $token = $this->tokenFor($this->userForRole(Role::MEMBER));

        $this->api('GET', '/api/v1/my/orders?status=teleported', $token)
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->api('GET', '/api/v1/my/orders?per_page=abc', $token)
            ->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->api('GET', '/api/v1/my/orders?search='.str_repeat('a', 101), $token)
            ->assertStatus(422)->assertJsonValidationErrors('search');
    }

    public function test_my_orders_list_returns_the_exact_keys_and_only_own_orders(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $other = $this->userForRole(Role::MEMBER);
        $mine = $this->order($me);
        $this->order($other);
        // A user_id in the query must never widen the result.
        $response = $this->api('GET', '/api/v1/my/orders?user_id='.$other->id, $this->tokenFor($me))->assertOk();

        $response->assertJsonStructure([
            'data',
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'per_page', 'total'],
        ]);
        $this->assertSame(1, $response->json('meta.total'));
        $this->assertSame($mine->id, $response->json('data.0.id'));
        $this->assertKeys([...self::BASE_KEYS, 'payment', 'customer'], $response->json('data.0'));
        $this->assertKeys(['method', 'status'], $response->json('data.0.payment'));
    }

    public function test_my_orders_list_filters_by_status_and_search(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $processing = $this->order($me);
        $this->order($me, ['status' => Transaction::COMPLETED]);
        $token = $this->tokenFor($me);

        $byStatus = $this->api('GET', '/api/v1/my/orders?status=processing', $token)->assertOk();
        $bySearch = $this->api('GET', '/api/v1/my/orders?search='.$processing->order_number, $token)->assertOk();

        $this->assertSame([$processing->id], collect($byStatus->json('data'))->pluck('id')->all());
        $this->assertSame([$processing->id], collect($bySearch->json('data'))->pluck('id')->all());
    }

    public function test_my_orders_list_caps_per_page_at_fifty(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $this->order($me);

        $this->api('GET', '/api/v1/my/orders?per_page=500', $this->tokenFor($me))
            ->assertOk()
            ->assertJsonPath('meta.per_page', 50);
    }

    // ------------------------------------------------------------------
    // GET /api/v1/my/orders/{order} (member)
    // ------------------------------------------------------------------

    public function test_my_order_detail_needs_a_token(): void
    {
        $order = $this->order($this->userForRole(Role::MEMBER));

        $this->api('GET', '/api/v1/my/orders/'.$order->id)->assertUnauthorized();
    }

    public function test_my_order_detail_is_not_for_staff_tokens(): void
    {
        $order = $this->order($this->userForRole(Role::MEMBER));
        $token = $this->tokenFor($this->userForRole(Role::OWNER));

        $this->api('GET', '/api/v1/my/orders/'.$order->id, $token)->assertForbidden();
    }

    public function test_another_members_order_is_404_and_looks_like_a_missing_one(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $theirs = $this->order($this->userForRole(Role::MEMBER));
        $token = $this->tokenFor($me);

        $foreign = $this->api('GET', '/api/v1/my/orders/'.$theirs->id, $token)->assertNotFound();
        $byNumber = $this->api('GET', '/api/v1/my/orders/'.$theirs->order_number, $token)->assertNotFound();
        $missing = $this->api('GET', '/api/v1/my/orders/999999', $token)->assertNotFound();

        $this->assertSame($missing->json('message'), $foreign->json('message'));
        $this->assertSame($missing->json('message'), $byNumber->json('message'));
    }

    public function test_my_order_detail_returns_the_exact_keys_by_id_and_by_order_number(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $order = $this->order($me);
        $token = $this->tokenFor($me);

        foreach ([$order->id, $order->order_number] as $key) {
            $response = $this->api('GET', '/api/v1/my/orders/'.$key, $token)->assertOk();

            $this->assertKeys(['data'], $response->json());
            $this->assertKeys([...self::BASE_KEYS, 'payment', 'items'], $response->json('data'));
            $this->assertKeys(['product_id', 'product_name', 'qty', 'unit_price', 'subtotal'], $response->json('data.items.0'));
            $this->assertSame($order->id, $response->json('data.id'));
        }
    }

    public function test_a_pos_sale_is_not_an_order_for_the_member_endpoints(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $pos = $this->order($me, ['transaction_type' => Transaction::TYPE_POS]);

        $this->api('GET', '/api/v1/my/orders/'.$pos->id, $this->tokenFor($me))->assertNotFound();
    }

    // ------------------------------------------------------------------
    // GET /api/v1/orders (admin_order, owner)
    // ------------------------------------------------------------------

    public function test_staff_orders_list_needs_a_token(): void
    {
        $this->api('GET', '/api/v1/orders')->assertUnauthorized();
    }

    public function test_staff_orders_list_is_not_for_members(): void
    {
        $token = $this->tokenFor($this->userForRole(Role::MEMBER));

        $this->api('GET', '/api/v1/orders', $token)->assertForbidden();
    }

    public function test_staff_orders_list_rejects_bad_input(): void
    {
        $token = $this->tokenFor($this->userForRole(Role::ADMIN_ORDER));

        $this->api('GET', '/api/v1/orders?status=teleported', $token)
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->api('GET', '/api/v1/orders?per_page=-3', $token)
            ->assertStatus(422)->assertJsonValidationErrors('per_page');
    }

    public function test_staff_orders_list_shows_every_members_online_orders_but_no_pos_sales(): void
    {
        $a = $this->order($this->userForRole(Role::MEMBER));
        $b = $this->order($this->userForRole(Role::MEMBER));
        $this->order($this->userForRole(Role::MEMBER), ['transaction_type' => Transaction::TYPE_POS]);

        foreach ([Role::ADMIN_ORDER, Role::OWNER] as $role) {
            $response = $this->api('GET', '/api/v1/orders', $this->tokenFor($this->userForRole($role)))->assertOk();

            $this->assertEqualsCanonicalizing([$a->id, $b->id], collect($response->json('data'))->pluck('id')->all());
            $this->assertKeys([...self::BASE_KEYS, 'payment', 'customer'], $response->json('data.0'));
            $this->assertKeys(['id', 'name'], $response->json('data.0.customer'));
        }
    }

    public function test_staff_orders_list_filters_and_caps_per_page(): void
    {
        $token = $this->tokenFor($this->userForRole(Role::ADMIN_ORDER));
        $processing = $this->order($this->userForRole(Role::MEMBER));
        $this->order($this->userForRole(Role::MEMBER), ['status' => Transaction::COMPLETED]);

        $byStatus = $this->api('GET', '/api/v1/orders?status=processing', $token)->assertOk();
        $bySearch = $this->api('GET', '/api/v1/orders?search='.$processing->order_number, $token)->assertOk();
        $capped = $this->api('GET', '/api/v1/orders?per_page=500', $token)->assertOk();

        $this->assertSame([$processing->id], collect($byStatus->json('data'))->pluck('id')->all());
        $this->assertSame([$processing->id], collect($bySearch->json('data'))->pluck('id')->all());
        $this->assertSame(50, $capped->json('meta.per_page'));
    }

    // ------------------------------------------------------------------
    // GET /api/v1/orders/{order} (admin_order, owner)
    // ------------------------------------------------------------------

    public function test_staff_order_detail_needs_a_token(): void
    {
        $order = $this->order($this->userForRole(Role::MEMBER));

        $this->api('GET', '/api/v1/orders/'.$order->id)->assertUnauthorized();
    }

    public function test_staff_order_detail_is_not_for_members(): void
    {
        $me = $this->userForRole(Role::MEMBER);
        $order = $this->order($me);

        $this->api('GET', '/api/v1/orders/'.$order->id, $this->tokenFor($me))->assertForbidden();
    }

    public function test_staff_order_detail_is_404_for_missing_orders_and_pos_sales(): void
    {
        $token = $this->tokenFor($this->userForRole(Role::OWNER));
        $pos = $this->order($this->userForRole(Role::MEMBER), ['transaction_type' => Transaction::TYPE_POS]);

        $this->api('GET', '/api/v1/orders/999999', $token)->assertNotFound();
        $this->api('GET', '/api/v1/orders/'.$pos->id, $token)->assertNotFound();
    }

    public function test_staff_order_detail_returns_the_exact_keys(): void
    {
        $order = $this->order($this->userForRole(Role::MEMBER), [
            'courier' => 'jne',
            'shipping_service' => 'REG',
            'shipping_address' => 'Jl. Merbabu No. 12, Malang',
            'shipping_phone' => '081234567890',
        ]);

        foreach ([Role::ADMIN_ORDER, Role::OWNER] as $role) {
            $response = $this->api('GET', '/api/v1/orders/'.$order->id, $this->tokenFor($this->userForRole($role)))
                ->assertOk();

            $this->assertKeys(['data'], $response->json());
            $this->assertKeys([...self::BASE_KEYS, 'payment', 'customer', 'items'], $response->json('data'));
            $this->assertKeys(['address', 'phone'], $response->json('data.shipping'));
            $this->assertSame('delivery', $response->json('data.fulfillment'));
        }
    }
}
