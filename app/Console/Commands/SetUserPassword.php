<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SetUserPassword extends Command
{
    protected $signature = 'users:password {email}';

    protected $description = 'Set a new password for one account (asked on screen, never passed as an argument)';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No account with that email.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('New password (at least 10 characters)');

        if (mb_strlen($password) < 10) {
            $this->error('The password must be at least 10 characters. Nothing was changed.');

            return self::FAILURE;
        }

        $user->forceFill(['password' => $password, 'remember_token' => null])->save();
        $user->tokens()->delete();

        $this->info("Password of {$user->email} changed.");

        return self::SUCCESS;
    }
}
