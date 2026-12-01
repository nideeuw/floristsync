<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Support\InteractsWithApiTokens;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class TransactionPolicyTest extends TestCase
{
    use InteractsWithApiTokens;
    use InteractsWithSeededRoles;
    use RefreshDatabase;

    private User $ownerMember;

    private User $otherMember;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();

        $this->ownerMember = $this->userForRole(Role::MEMBER);
        $this->otherMember = $this->userForRole(Role::MEMBER);
    }

    private function createOnlineOrder(User $user, string $status = Transaction::PROCESSING): Transaction
    {
        $order = Transaction::factory()->create([
            'user_id' => $user->id,
            'transaction_type' => Transaction::TYPE_ONLINE,
            'status' => $status,
        ]);

        Payment::factory()->create([
            'transaction_id' => $order->id,
            'payment_status' => $status === Transaction::PENDING_PAYMENT ? 'pending' : 'settlement',
        ]);

        return $order->fresh();
    }

    public function test_another_member_gets_404_on_all_customer_order_routes(): void
    {
        $pending = $this->createOnlineOrder($this->ownerMember, Transaction::PENDING_PAYMENT);
        $processing = $this->createOnlineOrder($this->ownerMember, Transaction::PROCESSING);
        $shipped = $this->createOnlineOrder($this->ownerMember, Transaction::SHIPPED);
        $completed = $this->createOnlineOrder($this->ownerMember, Transaction::COMPLETED);

        $this->actingAs($this->otherMember)
            ->get(route('track.pay', $pending))
            ->assertNotFound();

        $this->actingAs($this->otherMember)
            ->get(route('track.invoice', $completed))
            ->assertNotFound();

        $this->actingAs($this->otherMember)
            ->post(route('track.invoice.resend', $completed))
            ->assertNotFound();

        $this->actingAs($this->otherMember)
            ->post(route('track.received', $shipped))
            ->assertNotFound();

        $this->actingAs($this->otherMember)
            ->post(route('track.cancel', $processing), ['reason' => 'Not my order to cancel'])
            ->assertNotFound();

        $token = $this->tokenFor($this->otherMember);
        $this->api('GET', route('api.v1.my-orders.show', $processing, false), $token)
            ->assertNotFound();

        $this->assertSame(Transaction::PENDING_PAYMENT, $pending->fresh()->status);
        $this->assertSame(Transaction::PROCESSING, $processing->fresh()->status);
        $this->assertNull($processing->fresh()->cancel_request_status);
        $this->assertSame(Transaction::SHIPPED, $shipped->fresh()->status);
    }

    public function test_member_gets_404_when_opening_a_pos_sale_on_customer_routes(): void
    {
        $posSale = Transaction::factory()->create([
            'user_id' => $this->ownerMember->id,
            'transaction_type' => Transaction::TYPE_POS,
            'status' => Transaction::COMPLETED,
        ]);

        $this->actingAs($this->ownerMember)
            ->get(route('track.pay', $posSale))
            ->assertNotFound();

        $this->actingAs($this->ownerMember)
            ->get(route('track.invoice', $posSale))
            ->assertNotFound();

        $this->actingAs($this->ownerMember)
            ->post(route('track.invoice.resend', $posSale))
            ->assertNotFound();

        $this->actingAs($this->ownerMember)
            ->post(route('track.received', $posSale))
            ->assertNotFound();

        $this->actingAs($this->ownerMember)
            ->post(route('track.cancel', $posSale), ['reason' => 'Trying to cancel POS sale'])
            ->assertNotFound();

        $token = $this->tokenFor($this->ownerMember);
        $this->api('GET', route('api.v1.my-orders.show', $posSale, false), $token)
            ->assertNotFound();
    }

    public function test_policy_abilities_allow_owner_and_deny_other_member_with_404(): void
    {
        $order = $this->createOnlineOrder($this->ownerMember, Transaction::PROCESSING);

        foreach (['view', 'pay', 'cancel', 'invoice'] as $ability) {
            $this->assertTrue(Gate::forUser($this->ownerMember)->allows($ability, $order));

            $response = Gate::forUser($this->otherMember)->inspect($ability, $order);
            $this->assertTrue($response->denied());
            $this->assertSame(404, $response->status());
        }
    }
}
