<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use SocialiteProviders\Manager\OAuth2\User as MicrosoftUser;
use Tests\TestCase;

class MicrosoftSignInTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT = '11111111-2222-3333-4444-555555555555';
    private const STATE = 'state_0123456789abcdef';

    private function configure(array $overrides = []): void
    {
        config([
            'services.azure' => $overrides + [
                'client_id'     => 'client-id',
                'client_secret' => 'client-secret',
                'redirect'      => 'http://localhost:5173/auth/callback',
                'tenant'        => self::TENANT,
            ],
            'app.registration_domains' => ['segsolar.com'],
        ]);
    }

    /** Makes the code exchange with Microsoft return this account. */
    private function microsoftReturns(string $principalName, ?string $mail = null, string $id = 'ms-object-id', ?string $name = 'Wei Chen'): void
    {
        $account = (new MicrosoftUser)
            ->setRaw(['id' => $id, 'displayName' => $name, 'userPrincipalName' => $principalName, 'mail' => $mail])
            ->map(['id' => $id, 'name' => $name, 'email' => $principalName, 'avatar' => null]);

        $provider = Mockery::mock();
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($account);
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);
    }

    private function completeSignIn()
    {
        return $this->withSession(['helpdesk.microsoft' => [
            'state' => hash('sha256', self::STATE), 'expires' => now()->addMinutes(10)->timestamp,
        ]])->postJson('/api/auth/callback/microsoft', ['code' => 'abc', 'state' => self::STATE]);
    }

    public function test_spa_can_exchange_the_code_without_putting_it_in_the_api_url(): void
    {
        $this->configure();
        $redirect = $this->withCredentials()->getJson('/api/auth/redirect/microsoft?state='.self::STATE)
            ->assertOk()->assertSessionHas('helpdesk.microsoft.state', hash('sha256', self::STATE));
        $cookie = config('session.cookie');
        $this->withCookie($cookie, $redirect->getCookie($cookie)->getValue());
        $this->microsoftReturns('wei.chen@segsolar.com');
        $this->postJson('/api/auth/callback/microsoft', ['code' => 'abc', 'state' => self::STATE])
            ->assertOk()->assertJsonStructure(['user'])->assertJsonMissingPath('token')
            ->assertSessionMissing('helpdesk.microsoft');
        $this->postJson('/api/auth/callback/microsoft', ['code' => 'sample', 'state' => self::STATE])
            ->assertUnprocessable();
        $this->getJson('/api/auth/callback/microsoft?code=abc')->assertStatus(405);
    }

    public function test_a_missing_mismatched_or_expired_state_stops_the_exchange(): void
    {
        $this->configure();
        Socialite::shouldReceive('driver')->never();
        $callback = '/api/auth/callback/microsoft';
        $payload = ['code' => 'abc', 'state' => self::STATE];
        $this->postJson($callback, ['code' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('state');
        $this->postJson($callback, $payload)->assertUnprocessable();
        $this->withSession(['helpdesk.microsoft' => [
            'state' => hash('sha256', 'another-tab'), 'expires' => now()->addMinutes(10)->timestamp,
        ]])->postJson($callback, $payload)->assertUnprocessable()->assertSessionMissing('helpdesk.microsoft');
        $this->withSession(['helpdesk.microsoft' => [
            'state' => hash('sha256', self::STATE), 'expires' => now()->subSecond()->timestamp,
        ]])->postJson($callback, $payload)->assertUnprocessable()->assertSessionMissing('helpdesk.microsoft');
        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('security_logs', ['action' => 'microsoft_login', 'result' => 'blocked']);
    }

    // ── Switched on only for one specific tenant ───────────────────────────

    public function test_it_stays_off_while_the_tenant_accepts_any_microsoft_account(): void
    {
        foreach (['common', 'organizations', 'consumers', '', null] as $tenant) {
            $this->configure(['tenant' => $tenant]);

            $this->getJson('/api/auth/redirect/microsoft?state=' . self::STATE)->assertNotFound();
            $this->completeSignIn()->assertNotFound();
            $this->getJson('/api/auth/providers')->assertOk()->assertExactJson(['microsoft' => false]);
        }
    }

    public function test_it_stays_off_without_a_client_secret(): void
    {
        $this->configure(['client_secret' => null]);

        $this->getJson('/api/auth/redirect/microsoft?state=' . self::STATE)->assertNotFound();
        $this->getJson('/api/auth/providers')->assertExactJson(['microsoft' => false]);
    }

    public function test_the_sign_in_page_can_ask_whether_it_is_switched_on(): void
    {
        $this->configure();

        $this->getJson('/api/auth/providers')->assertOk()->assertExactJson(['microsoft' => true]);
    }

    // ── Redirect ───────────────────────────────────────────────────────────

    public function test_redirect_points_at_the_company_tenant_and_carries_the_callers_state(): void
    {
        $this->configure();

        $url = $this->getJson('/api/auth/redirect/microsoft?state=' . self::STATE)->assertOk()->json('url');

        $this->assertStringStartsWith('https://login.microsoftonline.com/' . self::TENANT . '/oauth2/v2.0/authorize', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(self::STATE, $query['state']);
        $this->assertSame('http://localhost:5173/auth/callback', $query['redirect_uri']);
    }

    public function test_redirect_needs_a_state_value(): void
    {
        $this->configure();

        $this->getJson('/api/auth/redirect/microsoft')->assertStatus(422);
        $this->getJson('/api/auth/redirect/microsoft?state=short')->assertStatus(422);
    }

    // ── Callback ───────────────────────────────────────────────────────────

    public function test_a_company_account_signs_in_and_gets_a_verified_active_account(): void
    {
        $this->configure();
        $this->microsoftReturns('Wei.Chen@SEGSolar.com');

        $response = $this->completeSignIn()->assertOk();

        $response->assertJsonMissingPath('token')->assertCookie(config('session.cookie'));
        $user = User::where('email', 'wei.chen@segsolar.com')->firstOrFail();
        $this->assertSame('ms-object-id', $user->microsoft_id);
        $this->assertSame('Wei Chen', $user->name);
        $this->assertSame('user', $user->fresh()->role);
        $this->assertTrue($user->fresh()->active);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_an_account_outside_the_allowed_domains_is_refused(): void
    {
        $this->configure();
        // What a guest of the tenant looks like.
        $this->microsoftReturns('someone_gmail.com#EXT#@segsolar.onmicrosoft.com', 'someone@gmail.com');

        $this->completeSignIn()->assertStatus(403);

        $this->assertSame(0, User::count());
    }

    public function test_the_mailbox_address_is_used_when_the_sign_in_name_is_on_another_domain(): void
    {
        $this->configure();
        $this->microsoftReturns('wei.chen@segsolar.onmicrosoft.com', 'wei.chen@segsolar.com');

        $this->completeSignIn()->assertOk();

        $this->assertTrue(User::where('email', 'wei.chen@segsolar.com')->exists());
    }

    public function test_an_existing_password_account_with_the_same_email_is_linked_not_duplicated(): void
    {
        $this->configure();
        $existing = User::factory()->create(['email' => 'wei.chen@segsolar.com', 'role' => 'it_staff', 'email_verified_at' => null]);
        $this->microsoftReturns('Wei.Chen@segsolar.com');

        $this->completeSignIn()->assertOk()->assertJsonPath('user.id', $existing->id);

        $this->assertSame(1, User::count());
        $existing->refresh();
        $this->assertSame('ms-object-id', $existing->microsoft_id);
        $this->assertSame('it_staff', $existing->role);
        $this->assertNotNull($existing->email_verified_at);
    }

    public function test_a_returning_account_is_found_by_its_microsoft_id_even_after_an_email_change(): void
    {
        $this->configure();
        $existing = User::factory()->create(['email' => 'old.name@segsolar.com', 'microsoft_id' => 'ms-object-id']);
        $this->microsoftReturns('new.name@segsolar.com');

        $this->completeSignIn()->assertOk()->assertJsonPath('user.id', $existing->id);

        $this->assertSame(1, User::count());
    }

    public function test_an_email_already_linked_to_another_microsoft_account_is_not_taken_over(): void
    {
        $this->configure();
        $existing = User::factory()->create(['email' => 'wei.chen@segsolar.com', 'microsoft_id' => 'previous-owner']);
        $this->microsoftReturns('wei.chen@segsolar.com');

        $this->completeSignIn()->assertStatus(403);

        $this->assertSame('previous-owner', $existing->fresh()->microsoft_id);
        $this->assertSame(0, $existing->tokens()->count());
    }

    public function test_a_disabled_account_cannot_sign_in(): void
    {
        $this->configure();
        User::factory()->create(['email' => 'wei.chen@segsolar.com', 'active' => false]);
        $this->microsoftReturns('wei.chen@segsolar.com');

        $this->completeSignIn()->assertStatus(403);
    }

    public function test_a_rejected_or_expired_code_is_a_client_error_not_a_crash(): void
    {
        $this->configure();
        $provider = Mockery::mock();
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andThrow(new \RuntimeException('invalid_grant'));
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);

        $this->completeSignIn()->assertStatus(422);

        $this->assertSame(0, User::count());
    }
}
