<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class ApiAuthService
{
    private static ?string $dummyHash = null;

    /**
     * Issue a token. Returns null for EVERY failure (unknown email, wrong password,
     * inactive user) so the caller can answer with one generic error.
     *
     * @return array<string, mixed>|null
     */
    public function login(string $email, string $password, string $deviceName): ?array
    {
        $user = User::with('role')->where('email', $email)->first();

        // Always verify a hash, so an unknown email costs the same time as a wrong password.
        $passwordOk = Hash::check($password, $user?->password ?? self::dummyHash());

        if (! $user || ! $passwordOk || ! $user->is_active) {
            return null;
        }

        $abilities = $this->abilitiesFor($user);
        $token = $user->createToken($deviceName, $abilities);
        $minutes = config('sanctum.expiration');

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => $minutes ? (int) $minutes * 60 : null,
            'abilities' => $abilities,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->role_name,
            ],
        ];
    }

    /**
     * Revoke only the token that made this request.
     */
    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    /**
     * @return string[]
     */
    public function abilitiesFor(User $user): array
    {
        $map = (array) config('floristsync.api_abilities', []);

        return array_values($map[$user->role?->role_name] ?? []);
    }

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make(Str::random(32));
    }
}
