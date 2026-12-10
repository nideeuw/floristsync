<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class PosShiftLifecycleTest extends TestCase
{
    use InteractsWithSeededRoles, RefreshDatabase;

    private User $cashier;

    private ShiftService $shifts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();

        $this->cashier = $this->userForRole(Role::CASHIER);
        $this->shifts = app(ShiftService::class);
    }

    public function test_login_and_the_pos_page_do_not_open_a_shift(): void
    {
        $this->login()->assertRedirect(route('cashier.pos'));

        $this->get(route('cashier.pos'))
            ->assertOk()
            ->assertSee('data-testid="shift-open"', false)
            ->assertDontSee('x-data="pos"', false);

        $this->assertSame(0, Shift::count());
    }

    public function test_cashier_opens_a_shift_with_opening_cash(): void
    {
        $this->actingAs($this->cashier)
            ->post(route('cashier.shift.open'), ['opening_cash' => 200000])
            ->assertRedirect(route('cashier.pos'));

        $this->assertSame(200000, $this->shifts->current($this->cashier)->opening_cash);

        $this->get(route('cashier.pos'))->assertOk()->assertSee('x-data="pos"', false);
    }

    public function test_opening_cash_is_required_and_a_second_open_is_refused(): void
    {
        $this->actingAs($this->cashier)
            ->post(route('cashier.shift.open'), [])
            ->assertSessionHasErrors('opening_cash');
        $this->assertSame(0, Shift::count());

        $this->shifts->open($this->cashier, 50000);

        $this->post(route('cashier.shift.open'), ['opening_cash' => 90000])
            ->assertSessionHas('error', 'You already have an active shift.');

        $this->assertSame(1, Shift::count());
        $this->assertSame(50000, $this->shifts->current($this->cashier)->opening_cash);
    }

    public function test_the_shift_survives_logout_and_login(): void
    {
        $shift = $this->shifts->open($this->cashier, 100000);

        $this->login();
        $this->post(route('cashier.logout'), ['closing_cash_counted' => 5])->assertRedirect(route('cashier.login'));
        $this->assertTrue($shift->fresh()->isOpen());

        $this->login();
        $this->get(route('cashier.pos'))->assertOk()->assertSee('x-data="pos"', false);

        $this->assertSame(1, Shift::count());
        $this->assertSame($shift->id, $this->shifts->current($this->cashier)->id);
    }

    public function test_counted_cash_is_required_to_close(): void
    {
        $shift = $this->shifts->open($this->cashier, 100000);

        $this->actingAs($this->cashier)
            ->post(route('cashier.shift.close'), ['closing_cash_counted' => ''])
            ->assertSessionHasErrors('closing_cash_counted');
        $this->postJson('/api/pos/shift/close')->assertJsonValidationErrors('closing_cash_counted');
        $this->assertTrue($shift->fresh()->isOpen());

        $this->post(route('cashier.shift.close'), ['closing_cash_counted' => 90000])
            ->assertRedirect(route('cashier.history'));

        $this->assertSame(-10000, $shift->fresh()->cash_difference);
    }

    public function test_a_sale_needs_an_active_shift(): void
    {
        $this->sell()->assertUnprocessable()
            ->assertJson(['message' => 'No active shift. Open a shift before making a sale.']);
        $this->assertSame(0, Transaction::count());

        $this->postJson('/api/pos/shift/opening-cash', ['opening_cash' => 1000])->assertNotFound();
        $this->assertSame(0, Shift::count());

        $shift = $this->shifts->open($this->cashier, 0);
        $this->sell()->assertCreated();
        $this->assertSame($shift->id, Transaction::sole()->shift_id);
    }

    public function test_a_shift_of_a_previous_day_must_be_closed_first(): void
    {
        $this->travelTo(today()->subDay()->setTime(10, 0));
        $shift = $this->shifts->open($this->cashier, 100000);
        $this->travelBack();

        $this->assertTrue($shift->fresh()->isStale());

        $this->actingAs($this->cashier)->get(route('cashier.pos'))
            ->assertOk()
            ->assertSee('data-testid="shift-stale"', false)
            ->assertDontSee('x-data="pos"', false);
        $this->sell()->assertUnprocessable();
        $this->post(route('cashier.shift.open'), ['opening_cash' => 0])->assertSessionHas('error');
        $this->assertSame(1, Shift::count());

        $this->followingRedirects()
            ->post(route('cashier.shift.close'), ['closing_cash_counted' => 100000])
            ->assertOk()
            ->assertSee("Shift #{$shift->id} Closed");

        $this->post(route('cashier.shift.open'), ['opening_cash' => 75000]);
        $this->assertFalse($this->shifts->current($this->cashier)->isStale());
    }

    private function login()
    {
        return $this->post(route('cashier.login.store'), [
            'email' => $this->cashier->email,
            'password' => 'password',
        ]);
    }

    private function sell()
    {
        $product = Product::factory()->create(['price' => 50000, 'stock' => 10]);

        return $this->actingAs($this->cashier)->postJson('/api/pos/transactions', [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 50000,
        ]);
    }
}
