<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Creates the first administrator on a fresh server, where the seeder no
 * longer creates demo accounts. The password is typed at a hidden prompt so
 * it never lands in shell history or the process list.
 */
class CreateAdmin extends Command
{
    private const MIN_PASSWORD_LENGTH = 12;

    protected $signature = 'helpdesk:create-admin
        {email : Sign-in address for the new administrator}
        {--name=Administrator : Display name}';

    protected $description = 'Create an administrator account (password is asked for interactively)';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $validator = Validator::make(['email' => $email], ['email' => 'required|email|unique:users,email']);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('email'));
            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (at least ' . self::MIN_PASSWORD_LENGTH . ' characters)');
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->error('Password is too short.');
            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('Confirm password')) {
            $this->error('Passwords do not match.');
            return self::FAILURE;
        }

        $user = new User([
            'name'     => (string) $this->option('name'),
            'email'    => $email,
            'password' => $password, // hashed by the model cast
            'role'     => 'admin',
            'active'   => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("Administrator {$email} created.");

        return self::SUCCESS;
    }
}
