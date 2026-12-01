<?php

namespace Tests\Feature\Api;

use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithApiTokens;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use InteractsWithApiTokens;
    use InteractsWithSeededRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();
    }

    public function test_it_needs_a_token(): void
    {
        $this->api('GET', '/api/v1/dashboard/summary')->assertUnauthorized();
    }

    public function test_it_is_only_for_the_owner(): void
    {
        foreach ([Role::MEMBER, Role::ADMIN_ORDER, Role::ADMIN_INVENTORY, Role::CASHIER] as $role) {
            $this->api('GET', '/api/v1/dashboard/summary', $this->tokenFor($this->userForRole($role)))
                ->assertForbidden();
        }
    }

    public function test_it_rejects_bad_input(): void
    {
        $token = $this->tokenFor($this->userForRole(Role::OWNER));

        foreach (['0', '91', 'abc', '-1'] as $days) {
            $this->api('GET', '/api/v1/dashboard/summary?days='.$days, $token)
                ->assertStatus(422)->assertJsonValidationErrors('days');
        }
    }

    public function test_it_returns_the_exact_keys(): void
    {
        $member = User::factory()->create(['role_id' => $this->roleId(Role::MEMBER), 'is_active' => true]);
        Transaction::factory()->processing()->create(['user_id' => $member->id]);

        $response = $this->api('GET', '/api/v1/dashboard/summary?days=7', $this->tokenFor($this->userForRole(Role::OWNER)))
            ->assertOk();

        $this->assertKeys(['data'], $response->json());
        $this->assertKeys([
            'days', 'today', 'cancelled', 'shifts_with_difference', 'channels', 'payment_methods',
            'top_products', 'recent_orders', 'successful_orders',
        ], $response->json('data'));
        $this->assertKeys(['revenue', 'shipping', 'orders', 'to_process', 'low_stock'], $response->json('data.today'));
        $this->assertKeys(['labels', 'data'], $response->json('data.channels'));
        $this->assertSame(7, $response->json('data.days'));
        $this->assertSame(1, $response->json('data.today.to_process'));
        $this->assertKeys(['id', 'order_number', 'status', 'total', 'payment', 'customer'],
            array_intersect_key($response->json('data.recent_orders.0'), array_flip(['id', 'order_number', 'status', 'total', 'payment', 'customer'])));
    }

    public function test_successful_orders_excludes_pending_and_cancelled(): void
    {
        $member = User::factory()->create(['role_id' => $this->roleId(Role::MEMBER), 'is_active' => true]);
        Transaction::factory()->processing()->create(['user_id' => $member->id]);
        Transaction::factory()->create(['user_id' => $member->id]);            // pending payment
        Transaction::factory()->cancelled()->create(['user_id' => $member->id]);

        $this->api('GET', '/api/v1/dashboard/summary', $this->tokenFor($this->userForRole(Role::OWNER)))
            ->assertOk()
            ->assertJsonPath('data.successful_orders', 1)
            ->assertJsonPath('data.days', 30);
    }
}
