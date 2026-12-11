<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Earlier versions of the seeder created the demo admin / IT-staff accounts on
 * every environment, with a password that is published in the repository.
 * Run this on a server before exposing it: it reports any demo account that
 * still has that password and, with --fix, locks it down.
 */
class SecureDemoAccounts extends Command
{
    protected $signature = 'helpdesk:secure-demo-accounts
        {--fix : Replace the default password with a random one and sign the account out}';

    protected $description = 'Find demo accounts that still use the published default password';

    public function handle(): int
    {
        $exposed = User::whereIn('email', array_keys(DatabaseSeeder::DEMO_ACCOUNTS))
            ->get()
            ->filter(fn (User $user) => Hash::check(DatabaseSeeder::DEMO_PASSWORD, $user->password));

        if ($exposed->isEmpty()) {
            $this->info('No demo account is using the default password.');
            return self::SUCCESS;
        }

        foreach ($exposed as $user) {
            $state = $user->active ? 'active' : 'disabled';
            $this->warn("{$user->email} ({$user->role}, {$state}) still uses the default password.");
        }

        if (!$this->option('fix')) {
            $this->line('Run again with --fix to replace the password and end existing sessions.');
            return self::FAILURE;
        }

        foreach ($exposed as $user) {
            $user->forceFill(['password' => Hash::make(Str::password(40))])->save();
            $user->tokens()->delete();
            $this->info("{$user->email}: password replaced, sessions ended.");
        }

        $this->line('Nobody knows the new passwords. To use one of these accounts again, set a password');
        $this->line('from Admin → Users, or use "Forgot password" if the address receives mail.');

        return self::SUCCESS;
    }
}
