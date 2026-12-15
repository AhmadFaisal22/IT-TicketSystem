<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class BrowserSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database', 'session.lifetime' => 480]);
        $this->user = User::factory()->create(['active' => true, 'email_verified_at' => now()])->refresh();
        $this->cookie = config('session.cookie');
        $this->withCredentials();
    }

    private function asBrowser(string $id): void
    {
        // PHP-FPM resolves a fresh default guard and session store on every request.
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->withCookie($this->cookie, $id);
    }

    private function login(): string
    {
        $before = str()->random(40);
        $this->asBrowser($before);
        $response = $this->postJson('/api/auth/login', ['email' => $this->user->email, 'password' => 'password']);
        $response->assertOk()->assertJsonMissingPath('token')->assertJsonMissingPath('user.session_version')
            ->assertJsonPath('user.id', $this->user->id);
        $cookie = $response->getCookie($this->cookie);
        $this->assertNotSame($before, $cookie->getValue());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertFalse($response->getCookie('XSRF-TOKEN', false)->isHttpOnly());
        $this->assertDatabaseHas('sessions', ['id' => $cookie->getValue(), 'user_id' => $this->user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        return $cookie->getValue();
    }

    public function test_login_rotates_the_session_and_logout_ends_only_that_browser(): void
    {
        $first = $this->login();
        $other = $this->login();
        $this->assertNotSame($first, $other);
        $this->asBrowser($first);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('id', $this->user->id);
        $this->asBrowser($first);
        $this->postJson('/api/auth/logout')->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => $first]);
        $this->asBrowser($first);
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->asBrowser($other);
        $this->getJson('/api/auth/me')->assertOk();
    }

    public function test_https_sign_in_keeps_the_session_cookie_secure_and_host_only(): void
    {
        config(['session.secure' => true, 'session.domain' => null]);
        $response = $this->postJson('/api/auth/login', [
            'email' => $this->user->email, 'password' => 'password',
        ])->assertOk();
        $cookie = $response->getCookie($this->cookie);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertNull($cookie->getDomain());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertTrue($response->getCookie('XSRF-TOKEN', false)->isSecure());
    }

    public function test_nonstandard_https_port_must_be_in_the_sanctum_origin_list(): void
    {
        $origin = 'https://helpdesk.example.test:8443';
        $this->withHeaders(['Origin' => $origin, 'Referer' => $origin.'/']);
        config(['sanctum.stateful' => ['helpdesk.example.test'], 'session.secure' => true]);

        $credentials = ['email' => $this->user->email, 'password' => 'password'];
        $this->postJson('/api/auth/login', $credentials)->assertStatus(419);
        $this->assertGuest();

        config(['sanctum.stateful' => ['helpdesk.example.test', 'helpdesk.example.test:8443']]);
        $this->postJson('/api/auth/login', $credentials)->assertOk()->assertJsonPath('user.id', $this->user->id);
    }

    public function test_session_expires_after_eight_idle_hours_and_activity_extends_it(): void
    {
        $session = $this->login();
        foreach ([470, 470] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->asBrowser($session);
            $this->getJson('/api/auth/me')->assertOk();
        }
        $this->travel(481)->minutes();
        $this->asBrowser($session);
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_background_polling_does_not_extend_the_session(): void
    {
        $session = $this->login();
        $this->asBrowser($session);
        $this->getJson('/api/auth/me')->assertOk()->assertHeader('X-Session-Idle-Seconds', '28800');
        $this->travel(470)->minutes();
        $this->asBrowser($session);
        $this->withHeader('X-Helpdesk-Background', '1')->getJson('/api/notifications/unread-count')
            ->assertOk()->assertHeaderMissing('X-Session-Idle-Seconds');
        $this->travel(11)->minutes();
        $this->asBrowser($session);
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_password_reset_revokes_all_sessions_even_after_a_late_session_write(): void
    {
        $first = $this->login();
        $second = $this->login();
        $snapshot = DB::table('sessions')->where('id', $first)->first();
        $this->asBrowser(str()->random(40));
        $this->postJson('/api/auth/reset-password', [
            'token' => Password::createToken($this->user), 'email' => $this->user->email,
            'password' => 'NewSecret#42', 'password_confirmation' => 'NewSecret#42',
        ])->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => $first]);
        $this->assertDatabaseMissing('sessions', ['id' => $second]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $this->user->id]);
        DB::table('sessions')->insert((array) $snapshot);
        foreach ([$first, $second] as $id) {
            $this->asBrowser($id);
            $this->getJson('/api/auth/me')->assertUnauthorized();
        }
    }

    public function test_deactivation_and_session_version_changes_reject_stale_cookies(): void
    {
        $session = $this->login();
        $this->user->update(['active' => false]);
        $this->asBrowser($session);
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->user->update(['active' => true]);
        $session = $this->login();
        $this->user->increment('session_version');
        $this->asBrowser($session);
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_old_browser_tokens_are_rejected_but_independent_api_tokens_still_work(): void
    {
        $legacy = $this->user->createToken('auth_token')->plainTextToken;
        $this->withoutHeader('Origin')->withToken($legacy)->getJson('/api/auth/me')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($this->user->createToken('reporting')->plainTextToken)->getJson('/api/auth/me')->assertOk();
    }

    public function test_non_stateful_login_cannot_obtain_a_credential(): void
    {
        $this->withHeader('Origin', 'https://unrelated.example.test')->postJson('/api/auth/login', [
            'email' => $this->user->email, 'password' => 'password',
        ])->assertStatus(419);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
