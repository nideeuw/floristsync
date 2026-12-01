<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Testing\TestResponse;

trait InteractsWithApiTokens
{
    /** A real Sanctum token. Default abilities are the ones the user's role gets at login. */
    protected function tokenFor(User $user, ?array $abilities = null): string
    {
        $abilities ??= config('floristsync.api_abilities.'.$user->role->role_name, []);

        return $user->createToken('test', $abilities)->plainTextToken;
    }

    /** A token whose only ability is one no v1 endpoint asks for: always 403 on an ability route. */
    protected function tokenWithoutAbility(User $user): string
    {
        return $this->tokenFor($user, ['pos:read']);
    }

    /** One API call. The guard cache is cleared so every call re-reads its own token. */
    protected function api(string $method, string $uri, ?string $token = null, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        if ($token !== null) {
            $this->withToken($token);
        }

        return $this->json($method, $uri, $data);
    }

    /** @param  string[]  $expected */
    protected function assertKeys(array $expected, array $actual): void
    {
        $this->assertEqualsCanonicalizing($expected, array_keys($actual));
    }
}
