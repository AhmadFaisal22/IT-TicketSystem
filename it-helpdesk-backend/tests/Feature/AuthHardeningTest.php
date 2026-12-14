<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_origin_csrf_initialization_sets_cookie_and_is_not_cacheable(): void
    {
        $response = $this->getJson('/api/auth/csrf-cookie');
        $response->assertNoContent()->assertCookie('XSRF-TOKEN');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_logout_revokes_the_submitted_token_only(): void
    {
        $user = User::factory()->create(['active' => true, 'email_verified_at' => now()]);
        $current = $user->createToken('current')->plainTextToken;
        $other = $user->createToken('other')->plainTextToken;

        $this->withToken($current)->postJson('/api/auth/logout')->assertOk();
        $this->assertSame(['other'], $user->tokens()->pluck('name')->all());
        Auth::forgetGuards();
        $this->withToken($current)->getJson('/api/auth/me')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($other)->getJson('/api/auth/me')->assertOk();
    }

    public function test_reset_link_keeps_email_and_token_out_of_http_query(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'test+mail@example.test', 'email_verified_at' => now()]);
        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notice) use ($user) {
            $link = $notice->toMail($user)->actionUrl;
            $this->assertNull(parse_url($link, PHP_URL_QUERY));
            parse_str(parse_url($link, PHP_URL_FRAGMENT), $params);
            $this->assertSame($user->email, $params['email']);
            $this->assertNotEmpty($params['token']);
            $this->postJson('/api/auth/reset-password', $params + [
                'password' => 'Testing#2468', 'password_confirmation' => 'Testing#2468',
            ])->assertOk();

            return true;
        });
    }

    private function verifiedUser(array $attributes = []): User
    {
        return User::factory()->create(['email_verified_at' => now()] + $attributes);
    }

    private function attemptLogin(string $email, string $password = 'wrong-password')
    {
        return $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password]);
    }

    // ── Rate limiting ──────────────────────────────────────────────────────

    public function test_failed_logins_for_one_account_do_not_lock_out_other_accounts_on_the_same_ip(): void
    {
        $victim = $this->verifiedUser();
        $other = $this->verifiedUser();

        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($victim->email)->assertStatus(401);
        }
        $this->attemptLogin($victim->email)->assertStatus(429);

        $this->attemptLogin($other->email, 'password')->assertOk();
    }

    public function test_login_limit_ignores_email_letter_case(): void
    {
        $victim = $this->verifiedUser(['email' => 'victim@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($victim->email)->assertStatus(401);
        }

        $this->attemptLogin('VICTIM@example.com')->assertStatus(429);
    }

    public function test_one_ip_cannot_try_unlimited_accounts(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->attemptLogin("nobody{$i}@example.com")->assertStatus(401);
        }

        $this->attemptLogin('nobody-final@example.com')->assertStatus(429);
    }

    public function test_failed_logins_do_not_use_up_the_password_reset_allowance(): void
    {
        $user = $this->verifiedUser();

        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($user->email)->assertStatus(401);
        }

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();
    }

    // ── Token revocation ───────────────────────────────────────────────────

    public function test_a_deactivated_users_existing_token_stops_working(): void
    {
        $user = $this->verifiedUser();
        $token = $user->createToken('session')->plainTextToken;

        $user->forceFill(['active' => false])->save();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(401);
    }

    public function test_deactivating_a_user_deletes_their_tokens(): void
    {
        $user = $this->verifiedUser();
        $user->createToken('session');
        $resetToken = Password::createToken($user);
        Sanctum::actingAs($this->verifiedUser(['role' => 'admin']));

        $this->patchJson("/api/users/{$user->id}/toggle-active")->assertOk();

        $this->assertFalse($user->fresh()->active);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertFalse(Password::tokenExists($user, $resetToken));
    }

    public function test_disabled_or_pending_accounts_cannot_request_or_redeem_reset_links(): void
    {
        Notification::fake();
        $generic = $this->postJson('/api/auth/forgot-password', ['email' => 'unknown@example.test'])->assertOk();
        foreach ([$this->verifiedUser(['active' => false]), User::factory()->create(['email_verified_at' => null])] as $user) {
            $this->postJson('/api/auth/forgot-password', ['email' => $user->email])
                ->assertOk()->assertExactJson($generic->json());
            $this->postJson('/api/auth/reset-password', [
                'email' => $user->email, 'token' => Password::createToken($user),
                'password' => 'Testing#2468', 'password_confirmation' => 'Testing#2468',
            ])->assertUnprocessable();
            $this->assertSame($user->password, $user->fresh()->password);
        }
        Notification::assertNothingSent();
    }

    public function test_admin_email_changes_revoke_sessions_and_links_for_the_original_address(): void
    {
        $user = $this->verifiedUser();
        $user->createToken('session');
        $resetToken = Password::createToken($user);
        Sanctum::actingAs($this->verifiedUser(['role' => 'admin']));

        $this->putJson("/api/users/{$user->id}", [
            'name' => $user->name, 'email' => 'new-address@example.test', 'role' => 'user',
        ])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertFalse(Password::tokenExists($user, $resetToken));
    }

    public function test_admin_password_change_signs_the_user_out_everywhere(): void
    {
        $user = $this->verifiedUser(['role' => 'user']);
        $user->createToken('session');
        Sanctum::actingAs($this->verifiedUser(['role' => 'admin']));

        $this->putJson("/api/users/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'role' => 'user',
        ])->assertOk();
        $this->assertSame(1, $user->tokens()->count(), 'an edit without a password change keeps sessions');

        $this->putJson("/api/users/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'role' => 'user', 'password' => 'A-new-passphrase-7',
        ])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
    }

    // ── Account creation / reset ───────────────────────────────────────────

    public function test_admin_created_user_can_sign_in_without_email_verification(): void
    {
        Sanctum::actingAs($this->verifiedUser(['role' => 'admin']));

        $this->postJson('/api/users', [
            'name' => 'New Hire', 'email' => 'new.hire@example.com',
            'password' => 'First-day-passphrase-7', 'role' => 'user',
        ])->assertCreated();

        $this->assertNotNull(User::where('email', 'new.hire@example.com')->first()->email_verified_at);

        Auth::forgetGuards();
        $this->attemptLogin('new.hire@example.com', 'First-day-passphrase-7')->assertOk();
    }

    public function test_password_reset_does_not_reveal_whether_an_email_is_registered(): void
    {
        $user = $this->verifiedUser();
        $payload = ['token' => 'not-a-real-token', 'password' => 'New-passphrase-1', 'password_confirmation' => 'New-passphrase-1'];

        $known = $this->postJson('/api/auth/reset-password', $payload + ['email' => $user->email]);
        $unknown = $this->postJson('/api/auth/reset-password', $payload + ['email' => 'nobody@example.com']);

        $known->assertStatus(422);
        $unknown->assertStatus(422);
        $this->assertSame($known->json('message'), $unknown->json('message'));
    }

    // ── SSO ────────────────────────────────────────────────────────────────

    public function test_sso_endpoints_do_not_exist_when_the_provider_is_not_configured(): void
    {
        config(['services.azure.client_id' => null]);

        $this->getJson('/api/auth/redirect/microsoft')->assertNotFound();
        $this->postJson('/api/auth/callback/microsoft', ['code' => 'abc'])->assertNotFound();
    }

    public function test_google_sign_in_does_not_exist_even_with_credentials_set(): void
    {
        config(['services.google' => [
            'client_id'     => 'client-id',
            'client_secret' => 'client-secret',
            'redirect'      => 'http://localhost/api/auth/callback/google',
        ]]);

        $this->getJson('/api/auth/redirect/google')->assertNotFound();
        $this->getJson('/api/auth/callback/google?code=abc')->assertNotFound();
    }
}
