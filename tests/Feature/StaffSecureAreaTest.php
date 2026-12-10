<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class StaffSecureAreaTest extends TestCase
{
    use InteractsWithSeededRoles, RefreshDatabase;

    private User $owner;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();

        $this->owner = $this->userForRole(Role::OWNER);
        $this->staff = $this->userForRole(Role::CASHIER);
    }

    public function test_staff_forms_carry_the_confirmation_modal(): void
    {
        foreach ([route('admin.staff.create'), route('admin.staff.edit', $this->staff)] as $url) {
            $this->actingAs($this->owner)->get($url)
                ->assertOk()
                ->assertSee('data-requires-password', false)
                ->assertSee('data-testid="password-confirm-modal"', false);
        }
    }

    public function test_update_still_needs_a_confirmation_and_changes_nothing_without_it(): void
    {
        $this->actingAs($this->owner)
            ->put(route('admin.staff.update', $this->staff), $this->payload())
            ->assertRedirect(route('password.confirm'));

        $this->assertNotSame('Renamed Cashier', $this->staff->fresh()->name);
    }

    public function test_wrong_password_in_the_modal_returns_a_json_error(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('password.confirm'), ['password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password')
            ->assertSessionMissing('auth.password_confirmed_at');
    }

    public function test_confirming_in_the_modal_lets_the_same_form_save_in_one_go(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('password.confirm'), ['password' => 'password'])
            ->assertOk()
            ->assertExactJson(['confirmed' => true])
            ->assertSessionHas('auth.password_confirmed_at');

        $this->put(route('admin.staff.update', $this->staff), $this->payload())
            ->assertRedirect(route('admin.staff.index'))
            ->assertSessionHas('success');

        $staff = $this->staff->fresh();
        $this->assertSame('Renamed Cashier', $staff->name);
        $this->assertTrue(Hash::check('New-Staff-Pass-1', $staff->password));
        $this->assertStringNotContainsString('New-Staff-Pass-1', json_encode(session()->all()));
    }

    private function payload(): array
    {
        return [
            'name' => 'Renamed Cashier',
            'email' => $this->staff->email,
            'phone' => '08123456789',
            'role_id' => $this->staff->role_id,
            'is_active' => '1',
            'password' => 'New-Staff-Pass-1',
            'password_confirmation' => 'New-Staff-Pass-1',
        ];
    }
}
