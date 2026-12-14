<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Department;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Self-registration: the password is chosen by whoever opens the emailed
 * link, never by whoever typed the address into the sign-up form.
 */
class RegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'new.person@segsolar.com';
    private const PASSWORD = 'Correct-horse-42';

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.registration_domains' => ['segsolar.com']]);
        $this->department = Department::create(['name' => 'Finance', 'name_zh' => '财务', 'active' => true]);
        Notification::fake();
    }

    private function register(array $overrides = [])
    {
        return $this->postJson('/api/auth/register', $overrides + [
            'name' => 'New Person',
            'email' => self::EMAIL,
            'department_id' => $this->department->id,
        ]);
    }

    /** Pulls token + email out of the link in the verification email. */
    private function linkParams(User $user): array
    {
        $params = [];
        Notification::assertSentTo($user, VerifyEmailNotification::class, function ($notification) use ($user, &$params) {
            $url = $notification->toMail($user)->actionUrl;
            $this->assertNull(parse_url($url, PHP_URL_QUERY));
            parse_str((string) parse_url($url, PHP_URL_FRAGMENT), $params);

            return true;
        });

        return $params;
    }

    private function verify(array $params, string $password = self::PASSWORD)
    {
        return $this->postJson('/api/auth/verify-email', [
            'token' => $params['token'] ?? 'missing',
            'email' => $params['email'] ?? self::EMAIL,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    private function login(string $password)
    {
        Auth::forgetGuards();

        return $this->postJson('/api/auth/login', ['email' => self::EMAIL, 'password' => $password]);
    }

    public function test_registering_creates_a_pending_account_without_a_password(): void
    {
        $this->register()->assertCreated();

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertNull($user->password);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_a_password_sent_with_the_sign_up_form_is_ignored(): void
    {
        $this->register(['password' => 'attacker-chosen-1'])->assertCreated();

        $this->assertNull(User::where('email', self::EMAIL)->firstOrFail()->password);
    }

    public function test_the_emailed_link_sets_the_password_and_activates_the_account(): void
    {
        $this->register()->assertCreated();
        $user = User::where('email', self::EMAIL)->firstOrFail();

        $this->verify($this->linkParams($user))->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->login(self::PASSWORD)->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('token');
    }

    public function test_the_link_refuses_a_weak_password_and_leaves_the_account_pending(): void
    {
        $this->register()->assertCreated();
        $user = User::where('email', self::EMAIL)->firstOrFail();

        $this->verify($this->linkParams($user), 'short1')->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_a_used_link_cannot_set_the_password_again(): void
    {
        $this->register()->assertCreated();
        $user = User::where('email', self::EMAIL)->firstOrFail();
        $params = $this->linkParams($user);
        $this->verify($params)->assertOk();

        $this->verify($params, 'Another-secret-99')->assertStatus(422);

        $this->login(self::PASSWORD)->assertOk();
    }

    public function test_signing_up_again_before_verifying_replaces_the_pending_details_and_the_link(): void
    {
        $this->register()->assertCreated();
        $user = User::where('email', self::EMAIL)->firstOrFail();
        $oldParams = $this->linkParams($user);

        $this->register(['name' => 'Corrected Name'])->assertCreated();

        $this->assertSame(1, User::where('email', self::EMAIL)->count());
        $this->assertSame('Corrected Name', $user->fresh()->name);
        $this->verify($oldParams)->assertStatus(422);
    }

    public function test_signing_up_again_clears_a_password_left_on_an_unverified_account(): void
    {
        // Rows like this come from the old flow, where the sign-up form set the password.
        $legacy = User::factory()->create([
            'email' => self::EMAIL, 'email_verified_at' => null, 'password' => Hash::make('attacker-chosen-1'),
        ]);

        $this->register()->assertCreated();

        $this->assertNull($legacy->fresh()->password);
    }

    public function test_signing_up_with_an_address_that_already_has_an_account_changes_nothing_and_says_the_same(): void
    {
        $existing = User::factory()->create(['email' => self::EMAIL, 'email_verified_at' => now(), 'name' => 'Real Owner']);
        $fresh = $this->register(['email' => 'someone.else@segsolar.com'])->assertCreated();

        $response = $this->register(['name' => 'Impostor']);

        $response->assertCreated()->assertExactJson($fresh->json());
        $this->assertSame('Real Owner', $existing->fresh()->name);
        Notification::assertNotSentTo($existing, VerifyEmailNotification::class);
    }

    public function test_disabled_pending_account_stays_blocked_and_old_links_cannot_be_reused(): void
    {
        $initial = $this->register()->assertCreated();
        $user = User::where('email', self::EMAIL)->firstOrFail();
        $params = $this->linkParams($user);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $toggle = "/api/users/{$user->id}/toggle-active";
        $this->patchJson($toggle)->assertOk();
        $this->assertDatabaseMissing('email_verification_tokens', ['email' => self::EMAIL]);
        Notification::fake();
        $this->register(['name' => 'Different'])->assertCreated()->assertExactJson($initial->json());
        Notification::assertNothingSent();
        $this->assertSame('New Person', $user->fresh()->name);
        $this->verify($params)->assertUnprocessable();
        $this->patchJson($toggle)->assertOk();
        $this->verify($params)->assertUnprocessable();
    }

    public function test_pending_accounts_that_were_never_verified_are_pruned_after_a_day(): void
    {
        $stale = User::factory()->create(['email_verified_at' => null, 'password' => null, 'created_at' => now()->subHours(25)]);
        $blocked = User::factory()->create(['active' => false, 'email_verified_at' => null, 'password' => null, 'created_at' => now()->subDays(2)]);
        $recent = User::factory()->create(['email_verified_at' => null, 'password' => null, 'created_at' => now()->subHours(2)]);
        $verified = User::factory()->create(['email_verified_at' => now(), 'created_at' => now()->subDays(30)]);
        $legacy = User::factory()->create(['email_verified_at' => null, 'created_at' => now()->subDays(30)]);
        $holdsAsset = User::factory()->create(['email_verified_at' => null, 'password' => null, 'created_at' => now()->subDays(3)]);
        Asset::factory()->create(['assigned_to' => $holdsAsset->id]);

        $this->artisan('helpdesk:prune-unverified')->assertSuccessful();

        $this->assertNull(User::find($stale->id));
        $this->assertNotNull(User::find($blocked->id));
        $this->assertNotNull(User::find($recent->id));
        $this->assertNotNull(User::find($verified->id));
        $this->assertNotNull(User::find($legacy->id), 'accounts that have a password are left for an admin to review');
        $this->assertNotNull(User::find($holdsAsset->id), 'accounts something else refers to are kept');
    }
}
