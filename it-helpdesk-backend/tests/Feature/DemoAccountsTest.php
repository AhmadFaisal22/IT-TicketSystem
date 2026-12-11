<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Department;
use App\Models\SlaPolicy;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The demo admin / IT-staff accounts share a well-known password, so they
 * must never be created on a production server, and there has to be a way to
 * neutralise the ones an earlier seed already created there.
 */
class DemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_seed_creates_reference_data_but_no_demo_accounts_or_sample_assets(): void
    {
        $this->app['env'] = 'production';

        Artisan::call('db:seed', ['--force' => true]);

        $this->assertSame(0, User::count());
        $this->assertSame(0, Asset::count());
        $this->assertGreaterThan(0, Department::count());
        $this->assertSame(4, SlaPolicy::count());
    }

    public function test_local_seed_creates_demo_accounts_that_can_sign_in(): void
    {
        $this->seed();

        foreach (DatabaseSeeder::DEMO_ACCOUNTS as $email => $role) {
            $user = User::where('email', $email)->first();

            $this->assertNotNull($user, "{$email} should be seeded outside production");
            $this->assertSame($role, $user->role);
            $this->assertNotNull($user->email_verified_at, "{$email} must be verified or it cannot sign in");
        }
    }

    public function test_audit_reports_demo_accounts_on_the_default_password_without_changing_them(): void
    {
        $this->seed();

        $this->artisan('helpdesk:secure-demo-accounts')
            ->expectsOutputToContain('admin@helpdesk.local')
            ->assertExitCode(1);

        $admin = User::where('email', 'admin@helpdesk.local')->first();
        $this->assertTrue(Hash::check(DatabaseSeeder::DEMO_PASSWORD, $admin->password));
    }

    public function test_fix_replaces_the_default_password_and_signs_the_account_out(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@helpdesk.local')->first();
        $admin->createToken('old-session');

        $this->artisan('helpdesk:secure-demo-accounts', ['--fix' => true])->assertExitCode(0);

        foreach (array_keys(DatabaseSeeder::DEMO_ACCOUNTS) as $email) {
            $user = User::where('email', $email)->first();
            $this->assertFalse(Hash::check(DatabaseSeeder::DEMO_PASSWORD, $user->password), "{$email} still has the default password");
        }
        $this->assertSame(0, $admin->tokens()->count());
    }

    public function test_accounts_whose_password_was_already_changed_are_left_alone(): void
    {
        $this->seed();
        foreach (array_keys(DatabaseSeeder::DEMO_ACCOUNTS) as $email) {
            User::where('email', $email)->first()->forceFill(['password' => Hash::make('a-private-passphrase')])->save();
        }
        $admin = User::where('email', 'admin@helpdesk.local')->first();
        $admin->createToken('current-session');
        $hashBefore = $admin->password;

        $this->artisan('helpdesk:secure-demo-accounts', ['--fix' => true])->assertExitCode(0);

        $this->assertSame($hashBefore, $admin->fresh()->password);
        $this->assertSame(1, $admin->tokens()->count());
    }

    public function test_create_admin_command_creates_a_verified_administrator(): void
    {
        $this->artisan("helpdesk:create-admin", ["email" => "it.lead@example.com", "--name" => "IT Lead"])
            ->expectsQuestion("Password (at least 12 characters)", "a-long-private-passphrase")
            ->expectsQuestion("Confirm password", "a-long-private-passphrase")
            ->assertExitCode(0);

        $user = User::where("email", "it.lead@example.com")->first();
        $this->assertNotNull($user);
        $this->assertSame("admin", $user->role);
        $this->assertSame("IT Lead", $user->name);
        $this->assertTrue($user->active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check("a-long-private-passphrase", $user->password));
    }

    public function test_create_admin_command_refuses_a_short_password(): void
    {
        $this->artisan("helpdesk:create-admin", ["email" => "it.lead@example.com"])
            ->expectsQuestion("Password (at least 12 characters)", "short")
            ->assertExitCode(1);

        $this->assertSame(0, User::count());
    }

    public function test_create_admin_command_refuses_an_address_that_is_already_registered(): void
    {
        User::factory()->create(["email" => "taken@example.com", "role" => "user"]);

        $this->artisan("helpdesk:create-admin", ["email" => "taken@example.com"])->assertExitCode(1);

        $this->assertSame("user", User::where("email", "taken@example.com")->first()->role);
    }
}
