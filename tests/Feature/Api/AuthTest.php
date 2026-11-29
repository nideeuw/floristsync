<?php

namespace Tests\Feature\Api;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractsWithSeededRoles;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use InteractsWithSeededRoles;
    use RefreshDatabase;

    private const PASSWORD = 'Secret-pass-123';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndMenus();
        config(['sanctum.expiration' => 60]);

        // Throwaway routes that exercise the guards the future v1 routes will use.
        Route::middleware(['auth:sanctum', 'api.active'])
            ->get('api/v1/_test/ping', fn () => response()->json(['ok' => true]));
        Route::middleware(['auth:sanctum', 'api.active', 'ability:orders:update'])
            ->get('api/v1/_test/ability', fn () => response()->json(['ok' => true]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeUser(string $role, bool $active = true): User
    {
        return User::factory()->create([
            'role_id' => $this->roleId($role),
            'is_active' => $active,
            'password' => self::PASSWORD,
        ]);
    }

    private function login(string $email, string $password = self::PASSWORD): TestResponse
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/login', ['email' => $email, 'password' => $password]);
    }

    private function tokenFor(User $user): string
    {
        return (string) $this->login($user->email)->assertOk()->json('token');
    }

    private function getWithToken(string $uri, string $token): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($uri);
    }

    public function test_login_returns_a_token_with_the_role_abilities(): void
    {
        $user = $this->makeUser(Role::ADMIN_ORDER);

        $this->login($user->email)
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 3600)
            ->assertJsonPath('user.role', Role::ADMIN_ORDER)
            ->assertJsonPath('abilities', config('floristsync.api_abilities.'.Role::ADMIN_ORDER))
            ->assertJsonStructure(['token']);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_bad_password_inactive_user_and_unknown_email_get_the_same_error(): void
    {
        $active = $this->makeUser(Role::MEMBER);
        $inactive = $this->makeUser(Role::MEMBER, false);

        $wrong = $this->login($active->email, 'wrong-password')->assertUnauthorized();
        $off = $this->login($inactive->email)->assertUnauthorized();
        $unknown = $this->login('nobody@floristsync.test')->assertUnauthorized();

        $this->assertSame($wrong->getContent(), $off->getContent());
        $this->assertSame($wrong->getContent(), $unknown->getContent());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = $this->makeUser(Role::MEMBER);
        $first = $this->tokenFor($user);
        $second = $this->tokenFor($user);

        $this->app['auth']->forgetGuards();
        $this->withToken($first)->postJson('/api/v1/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->getWithToken('/api/v1/_test/ping', $first)->assertUnauthorized();
        $this->getWithToken('/api/v1/_test/ping', $second)->assertOk();
    }

    public function test_expired_token_is_unauthorized(): void
    {
        $token = $this->tokenFor($this->makeUser(Role::MEMBER));

        $this->getWithToken('/api/v1/_test/ping', $token)->assertOk();

        Carbon::setTestNow(now()->addMinutes(61));

        $this->getWithToken('/api/v1/_test/ping', $token)->assertUnauthorized();
    }

    public function test_wrong_ability_is_forbidden(): void
    {
        $member = $this->tokenFor($this->makeUser(Role::MEMBER));
        $admin = $this->tokenFor($this->makeUser(Role::ADMIN_ORDER));

        $this->getWithToken('/api/v1/_test/ability', $member)->assertForbidden();
        $this->getWithToken('/api/v1/_test/ability', $admin)->assertOk();
    }

    public function test_tokens_are_deleted_when_a_user_is_deactivated(): void
    {
        foreach ([Role::MEMBER, Role::CASHIER] as $role) {
            $user = $this->makeUser($role);
            $other = $this->makeUser($role);
            $user->createToken('a', ['x']);
            $user->createToken('b', ['x']);
            $other->createToken('c', ['x']);

            // An unrelated change keeps the tokens.
            $user->name = 'Renamed';
            $user->save();
            $this->assertSame(2, $user->tokens()->count());

            $user->is_active = false;
            $user->save();

            $this->assertSame(0, $user->tokens()->count());
            $this->assertSame(1, $other->tokens()->count());
        }
    }

    public function test_inactive_user_with_a_token_gets_json_403_and_the_token_is_deleted(): void
    {
        $user = $this->makeUser(Role::MEMBER, false);
        $plain = $user->createToken('old', ['x'])->plainTextToken;

        $this->getWithToken('/api/v1/_test/ping', $plain)
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account has been deactivated.');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_login_is_throttled_to_five_attempts_per_minute(): void
    {
        $user = $this->makeUser(Role::MEMBER);

        for ($i = 0; $i < 5; $i++) {
            $this->login($user->email, 'wrong-password')->assertUnauthorized();
        }

        $this->login($user->email, 'wrong-password')
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many requests. Please try again later.');
    }
}
