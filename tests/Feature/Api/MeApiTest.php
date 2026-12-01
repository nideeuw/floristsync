<?php

namespace Tests\Feature\Api;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithApiTokens;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class MeApiTest extends TestCase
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
        $this->api('GET', '/api/v1/me')->assertUnauthorized();
    }

    // GET /me has no ability on purpose: every logged-in token may read its own profile.
    // The 403 case is the deactivated account.
    public function test_a_deactivated_account_is_forbidden(): void
    {
        $user = $this->userForRole(Role::MEMBER);
        $token = $this->tokenFor($user);

        $user->is_active = false;
        $user->save();

        // Deactivating deletes the tokens, so use one issued afterwards to reach the middleware.
        $late = $user->createToken('late', ['catalog:read'])->plainTextToken;

        $this->api('GET', '/api/v1/me', $token)->assertUnauthorized();
        $this->api('GET', '/api/v1/me', $late)->assertForbidden();
    }

    public function test_it_returns_the_exact_keys_and_the_token_abilities(): void
    {
        $user = $this->userForRole(Role::ADMIN_ORDER);
        $abilities = config('floristsync.api_abilities.'.Role::ADMIN_ORDER);

        $response = $this->api('GET', '/api/v1/me', $this->tokenFor($user))->assertOk();

        $this->assertKeys(['data', 'abilities'], $response->json());
        $this->assertKeys(['id', 'name', 'email', 'phone', 'role'], $response->json('data'));
        $this->assertSame($user->id, $response->json('data.id'));
        $this->assertSame(Role::ADMIN_ORDER, $response->json('data.role'));
        $this->assertSame($abilities, $response->json('abilities'));
        $this->assertArrayNotHasKey('password', $response->json('data'));
    }
}
