<?php

namespace Tests\Feature;

use App\Events\OrderPaid;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class PaymentReadOnlyGetTest extends TestCase
{
    use InteractsWithSeededRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();
        Event::fake([OrderPaid::class]);
    }

    public function test_get_pay_page_does_not_call_midtrans_or_change_the_order(): void
    {
        $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('getStatus');
        });

        $member = $this->userForRole(Role::MEMBER);
        $transaction = $this->pendingOrder($member);

        $this->actingAs($member)
            ->get(route('track.pay', $transaction))
            ->assertOk();

        $this->assertUnchanged($transaction);
    }

    public function test_get_payment_status_endpoint_is_gone_and_does_not_change_the_order(): void
    {
        $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('getStatus');
        });

        $member = $this->userForRole(Role::MEMBER);
        $transaction = $this->pendingOrder($member);

        $this->actingAs($member)
            ->getJson("/api/customer/orders/{$transaction->id}/payment-status")
            ->assertStatus(405);

        $this->assertUnchanged($transaction);
    }

    public function test_post_resume_marks_a_settled_order_as_paid(): void
    {
        $member = $this->userForRole(Role::MEMBER);
        $transaction = $this->pendingOrder($member);

        $this->mockRemoteStatus($transaction, 'settlement');

        $this->actingAs($member)
            ->post(route('track.pay.resume', $transaction))
            ->assertRedirect(route('track', ['order' => $transaction->order_number]));

        $this->assertSame(Transaction::PROCESSING, $transaction->fresh()->status);
    }

    public function test_post_resume_with_unknown_remote_status_goes_back_to_the_payment_page(): void
    {
        $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getStatus')->once()->andReturn(['status_code' => '404']);
        });

        $member = $this->userForRole(Role::MEMBER);
        $transaction = $this->pendingOrder($member);

        $this->actingAs($member)
            ->post(route('track.pay.resume', $transaction))
            ->assertRedirect(route('track.pay', $transaction));

        $this->assertUnchanged($transaction);
    }

    public function test_post_payment_status_syncs_a_settled_order(): void
    {
        $member = $this->userForRole(Role::MEMBER);
        $transaction = $this->pendingOrder($member);

        $this->mockRemoteStatus($transaction, 'settlement');

        $this->actingAs($member)
            ->postJson("/api/customer/orders/{$transaction->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('is_paid', true);

        $this->assertSame(Transaction::PROCESSING, $transaction->fresh()->status);
    }

    public function test_another_member_cannot_trigger_the_sync(): void
    {
        $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('getStatus');
        });

        $owner = $this->userForRole(Role::MEMBER);
        $other = $this->userForRole(Role::MEMBER);
        $transaction = $this->pendingOrder($owner);

        $this->actingAs($other)
            ->post(route('track.pay.resume', $transaction))
            ->assertNotFound();

        $this->actingAs($other)
            ->postJson("/api/customer/orders/{$transaction->id}/payment-status")
            ->assertForbidden();

        $this->assertUnchanged($transaction);
    }

    public function test_guest_cannot_post_the_sync(): void
    {
        $member = $this->userForRole(Role::MEMBER);
        $transaction = $this->pendingOrder($member);

        $this->post(route('track.pay.resume', $transaction))->assertRedirect(route('login'));
    }

    private function pendingOrder(User $member): Transaction
    {
        $transaction = Transaction::create([
            'user_id' => $member->id,
            'transaction_type' => Transaction::TYPE_ONLINE,
            'status' => Transaction::PENDING_PAYMENT,
            'total' => 50000,
        ]);

        Payment::create([
            'transaction_id' => $transaction->id,
            'midtrans_order_id' => 'FS-'.$transaction->id.'-TEST01',
            'payment_status' => 'pending',
            'amount' => 50000,
        ]);

        return $transaction->fresh();
    }

    private function mockRemoteStatus(Transaction $transaction, string $status): void
    {
        $this->mock(MidtransService::class, function (MockInterface $mock) use ($transaction, $status) {
            $mock->shouldReceive('getStatus')->once()->andReturn([
                'status_code' => '200',
                'order_id' => 'FS-'.$transaction->id.'-TEST01',
                'transaction_status' => $status,
                'fraud_status' => 'accept',
                'payment_type' => 'qris',
                'gross_amount' => '50000.00',
            ]);
        });
    }

    private function assertUnchanged(Transaction $transaction): void
    {
        $fresh = $transaction->fresh(['payment']);

        $this->assertSame(Transaction::PENDING_PAYMENT, $fresh->status);
        $this->assertSame('pending', $fresh->payment->payment_status);
        $this->assertNull($fresh->payment->payment_date);
    }
}
