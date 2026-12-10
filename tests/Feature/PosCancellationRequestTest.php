<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Menu;
use App\Models\MenuPermission;
use App\Models\Payment;
use App\Models\PosCancellationRequest;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use App\Services\MenuPermissionService;
use App\Services\PosCancellationRequestService;
use App\Services\ReportService;
use App\Services\ShiftService;
use Database\Seeders\RolesMenusSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCancellationRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private User $owner;

    private Product $product;

    private ShiftService $shifts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesMenusSeeder::class);

        $this->cashier = $this->userWithRole(Role::CASHIER);
        $this->owner = $this->userWithRole(Role::OWNER);
        $this->product = Product::factory()->create(['price' => 50000, 'stock' => 10]);
        $this->shifts = app(ShiftService::class);
    }

    public function test_cashier_requests_a_cancellation_after_the_shift_is_closed(): void
    {
        $sale = $this->closedShiftSale();

        $this->actingAs($this->cashier)->get(route('cashier.cancel'))
            ->assertOk()
            ->assertSee('pos-request-open-'.$sale->order_number)
            ->assertDontSee('pos-cancel-open-'.$sale->order_number);

        $this->actingAs($this->cashier)
            ->post(route('cashier.cancel.request', $sale), ['reason' => 'Wrong item', 'refund_method' => 'cash'])
            ->assertSessionHas('success');

        $request = PosCancellationRequest::sole();
        $this->assertSame(PosCancellationRequest::PENDING, $request->status);
        $this->assertSame($this->cashier->id, $request->requested_by);
        $this->assertSame(Transaction::COMPLETED, $sale->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'pos.cancellation_requested')->where('entity_id', $sale->id)->exists());
    }

    public function test_reason_is_required(): void
    {
        $sale = $this->closedShiftSale();

        $this->actingAs($this->cashier)
            ->post(route('cashier.cancel.request', $sale), ['reason' => ' ', 'refund_method' => 'cash'])
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, PosCancellationRequest::count());
    }

    public function test_a_sale_that_can_be_cancelled_directly_is_not_requested(): void
    {
        $sale = $this->sale($this->shifts->open($this->cashier));

        $this->actingAs($this->cashier)
            ->post(route('cashier.cancel.request', $sale), ['reason' => 'Wrong item', 'refund_method' => 'cash'])
            ->assertSessionHas('error', 'This transaction can still be cancelled directly.');

        $this->assertSame(0, PosCancellationRequest::count());
    }

    public function test_a_transaction_gets_only_one_request(): void
    {
        $sale = $this->closedShiftSale();
        $this->request($sale);

        $this->actingAs($this->cashier)
            ->post(route('cashier.cancel.request', $sale), ['reason' => 'Again', 'refund_method' => 'cash'])
            ->assertSessionHas('error', 'A cancellation request for this transaction is already waiting for a decision.');

        $this->assertSame(1, PosCancellationRequest::count());
    }

    public function test_cashier_cannot_request_or_see_the_sale_of_another_cashier(): void
    {
        $sale = $this->closedShiftSale();
        $this->request($sale, 'Secret reason');
        $other = $this->userWithRole(Role::CASHIER);

        $this->actingAs($other)
            ->post(route('cashier.cancel.request', $sale), ['reason' => 'Not mine', 'refund_method' => 'cash'])
            ->assertNotFound();

        $this->actingAs($other)->get(route('cashier.cancel'))->assertOk()->assertDontSee('Secret reason');
        $this->actingAs($this->cashier)->get(route('cashier.cancel'))->assertOk()->assertSee('Secret reason');
    }

    public function test_cashier_finds_older_sales_with_the_date_filter(): void
    {
        $sale = $this->closedShiftSale();
        $this->travel(3)->days();

        $this->actingAs($this->cashier)->get(route('cashier.cancel'))->assertDontSee($sale->order_number);
        $this->actingAs($this->cashier)
            ->get(route('cashier.cancel', ['date' => $sale->created_on->toDateString()]))
            ->assertSee('pos-request-open-'.$sale->order_number);
        $this->actingAs($this->cashier)->get('/pos/cancel?date=not-a-date')->assertOk();
    }

    public function test_owner_sees_the_badge_the_list_and_the_detail(): void
    {
        $this->actingAs($this->owner)->get(route('admin.cancellation-requests'))->assertOk()->assertDontSee('menu-badge');

        $sale = $this->closedShiftSale();
        $request = $this->request($sale, 'Customer returned it');

        $this->actingAs($this->owner)->get(route('admin.cancellation-requests'))
            ->assertOk()
            ->assertSee('menu-badge')
            ->assertSee($sale->order_number);

        $this->actingAs($this->owner)->get(route('admin.cancellation-requests.show', $request))
            ->assertOk()
            ->assertSee($sale->order_number)
            ->assertSee($this->product->product_name)
            ->assertSee(rupiah($sale->total))
            ->assertSee($this->cashier->name)
            ->assertSee('Customer returned it');
    }

    public function test_approve_cancels_the_sale_and_returns_the_stock_once(): void
    {
        $sale = $this->closedShiftSale(qty: 3);
        $request = $this->request($sale);
        $this->assertSame(7, $this->product->fresh()->stock);

        $this->actingAs($this->owner)
            ->patch(route('admin.cancellation-requests.approve', $request), ['decision_note' => ''])
            ->assertRedirect(route('admin.cancellation-requests.show', $request))
            ->assertSessionHas('success');

        $sale->refresh();
        $this->assertSame(Transaction::CANCELLED, $sale->status);
        $this->assertSame($this->owner->id, $sale->cancelled_by);
        $this->assertSame('cash', $sale->refund_method);
        $this->assertSame(PosCancellationRequest::APPROVED, $request->fresh()->status);
        $this->assertSame($this->owner->id, $request->fresh()->decided_by);
        $this->assertSame(10, $this->product->fresh()->stock);
        $this->assertTrue(AuditLog::where('action', 'pos.cancellation_approved')->where('user_id', $this->owner->id)->exists());

        $this->actingAs($this->owner)
            ->patch(route('admin.cancellation-requests.approve', $request))
            ->assertSessionHas('error', 'This request was already approved.');
        $this->assertSame(10, $this->product->fresh()->stock);
    }

    public function test_reject_needs_a_note_and_leaves_the_sale_alone(): void
    {
        $sale = $this->closedShiftSale();
        $request = $this->request($sale);

        $this->actingAs($this->owner)
            ->patch(route('admin.cancellation-requests.reject', $request), ['decision_note' => ''])
            ->assertSessionHasErrors('decision_note');
        $this->assertTrue($request->fresh()->isPending());

        $this->actingAs($this->owner)
            ->patch(route('admin.cancellation-requests.reject', $request), ['decision_note' => 'Item was used'])
            ->assertSessionHas('success');

        $this->assertSame(PosCancellationRequest::REJECTED, $request->fresh()->status);
        $this->assertSame(Transaction::COMPLETED, $sale->fresh()->status);
        $this->assertSame(9, $this->product->fresh()->stock);
        $this->assertTrue(AuditLog::where('action', 'pos.cancellation_rejected')->exists());

        $this->actingAs($this->cashier)->get(route('cashier.cancel'))->assertSee('Item was used');
    }

    public function test_only_the_approve_permission_allows_a_decision(): void
    {
        $request = $this->request($this->closedShiftSale());

        foreach ([Role::ADMIN_ORDER, Role::ADMIN_INVENTORY, Role::CASHIER, Role::MEMBER] as $role) {
            $user = $role === Role::CASHIER ? $this->cashier : $this->userWithRole($role);
            $response = $this->actingAs($user)->patch(route('admin.cancellation-requests.approve', $request));
            $this->assertContains($response->status(), [302, 403, 404], $role);
            $this->assertTrue($request->fresh()->isPending(), $role);
        }

        MenuPermission::where('menu_id', Menu::where('url_link', 'admin.cancellation-requests')->value('id'))
            ->update(['is_approve' => false]);
        MenuPermissionService::flushCache();

        $this->actingAs($this->owner)->get(route('admin.cancellation-requests.show', $request))
            ->assertOk()
            ->assertDontSee('request-approve');
        $this->actingAs($this->owner)
            ->patch(route('admin.cancellation-requests.approve', $request))
            ->assertForbidden();
        $this->assertTrue($request->fresh()->isPending());
    }

    public function test_sales_report_drops_the_sale_after_approval(): void
    {
        $sale = $this->closedShiftSale();
        $request = $this->request($sale);
        $revenue = fn () => app(ReportService::class)->paymentMethodShare(today(), today()->endOfDay())->sum('revenue');

        $this->assertSame(50000, $revenue());
        app(PosCancellationRequestService::class)->approve($request, $this->owner);
        $this->assertSame(0, $revenue());
    }

    public function test_cash_refund_is_counted_once_in_the_shift_that_pays_it(): void
    {
        $sale = $this->closedShiftSale();
        $oldShift = $sale->shift;
        $this->assertSame(0, $oldShift->cash_difference);
        $request = $this->request($sale);
        $newShift = $this->shifts->open($this->cashier, 200000);

        app(PosCancellationRequestService::class)->approve($request, $this->owner);

        $this->assertSame($newShift->id, $request->fresh()->refund_shift_id);
        $this->assertSame(150000, $this->shifts->getCashReconciliation($oldShift->fresh())['expected_cash']);
        $this->assertSame(0, $oldShift->fresh()->cash_difference);
        $this->assertSame(150000, $this->shifts->getCashReconciliation($newShift)['expected_cash']);
        $this->assertSame(0, $this->shifts->close($newShift, 150000)->cash_difference);
    }

    public function test_refund_approved_without_an_open_shift_moves_to_the_next_shift(): void
    {
        $request = $this->request($this->closedShiftSale());

        app(PosCancellationRequestService::class)->approve($request, $this->owner);
        $this->assertNull($request->fresh()->refund_shift_id);

        $next = $this->shifts->open($this->cashier, 200000);
        $this->assertSame($next->id, $request->fresh()->refund_shift_id);
        $this->assertSame(150000, $this->shifts->getCashReconciliation($next)['expected_cash']);

        $this->shifts->close($next, 150000);
        $later = $this->shifts->open($this->cashier, 200000);
        $this->assertSame(200000, $this->shifts->getCashReconciliation($later)['expected_cash']);
    }

    public function test_a_non_cash_refund_does_not_touch_the_drawer(): void
    {
        $request = $this->request($this->closedShiftSale(), refundMethod: 'debit');
        $shift = $this->shifts->open($this->cashier, 200000);

        app(PosCancellationRequestService::class)->approve($request, $this->owner);

        $this->assertSame(200000, $this->shifts->getCashReconciliation($shift)['expected_cash']);
    }

    public function test_approval_rolls_back_when_the_sale_is_no_longer_completed(): void
    {
        $sale = $this->closedShiftSale();
        $request = $this->request($sale);
        $sale->update(['status' => Transaction::CANCELLED]);

        try {
            app(PosCancellationRequestService::class)->approve($request, $this->owner);
            $this->fail('The approval should have been refused.');
        } catch (DomainException $e) {
            $this->assertSame('This transaction has already been cancelled.', $e->getMessage());
        }

        $this->assertTrue($request->fresh()->isPending());
        $this->assertSame(9, $this->product->fresh()->stock);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $role)->value('id'),
            'is_active' => true,
        ]);
    }

    private function request(Transaction $sale, string $reason = 'Wrong item', string $refundMethod = 'cash'): PosCancellationRequest
    {
        return app(PosCancellationRequestService::class)->submit($sale, $this->cashier, $reason, $refundMethod);
    }

    /** A cash sale in a shift that was counted and closed without a difference. */
    private function closedShiftSale(int $qty = 1): Transaction
    {
        $shift = $this->shifts->open($this->cashier, 100000);
        $sale = $this->sale($shift, $qty);
        $this->shifts->close($shift, 100000 + $sale->total);

        return $sale->refresh();
    }

    private function sale(Shift $shift, int $qty = 1): Transaction
    {
        $total = $this->product->price * $qty;

        $sale = Transaction::create([
            'cashier_id' => $this->cashier->id,
            'shift_id' => $shift->id,
            'transaction_type' => Transaction::TYPE_POS,
            'status' => Transaction::COMPLETED,
            'total' => $total,
        ]);

        TransactionDetail::create([
            'transaction_id' => $sale->id,
            'product_id' => $this->product->id,
            'qty' => $qty,
            'unit_price' => $this->product->price,
            'subtotal' => $total,
        ]);

        Payment::create([
            'transaction_id' => $sale->id,
            'payment_method' => 'cash',
            'payment_status' => 'settlement',
            'amount' => $total,
            'payment_date' => now(),
        ]);

        $this->product->stocks()->create(['quantity_change' => -$qty, 'change_type' => 'out', 'notes' => 'Test sale', 'date' => now()]);

        return $sale->refresh();
    }
}
