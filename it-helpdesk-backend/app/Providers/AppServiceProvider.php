<?php

namespace App\Providers;

use App\Models\SecurityLog;
use App\Services\Scanning\ClamAvScanner;
use App\Services\Scanning\NullScanner;
use App\Services\Scanning\Scanner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Scanner::class, function () {
            $clamav = config('services.clamav');

            return filled($clamav['host'] ?? null)
                ? new ClamAvScanner($clamav['host'], (int) ($clamav['port'] ?? 3310), (int) ($clamav['timeout'] ?? 30))
                : new NullScanner;
        });
    }

    public function boot(): void
    {
        $this->app['events']->listen(SocialiteWasCalled::class, function ($event) {
            $event->extendSocialite('azure', \SocialiteProviders\Azure\Provider::class);
        });

        // One password rule for every place a password is chosen: at least 8
        // characters with letters, numbers, an uppercase letter and a symbol.
        Password::defaults(fn () => Password::min(8)->letters()->numbers()->symbols()->rules([
            function (string $attribute, mixed $value, \Closure $fail) {
                if (!preg_match('/\p{Lu}/u', (string) $value)) {
                    $fail('The :attribute field must contain at least one uppercase letter.');
                }
            },
        ]));

        // Global API limit: per user when authenticated, per IP otherwise.
        // Auth routes add their own stricter named limiters below.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(100)->by($request->user()?->id ?: $request->ip());
        });

        // Sign-in: 5 tries a minute per account from one address, so guessing
        // one person's password cannot lock everyone else behind the same
        // office IP out; plus a cap on how many accounts one address may try.
        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(5)->by($email . '|' . $request->ip()),
                Limit::perMinute(30)->by('ip|' . $request->ip()),
            ];
        });

        // Each unauthenticated flow gets its own allowance (a bare throttle:5,1
        // shares a single counter across every route that uses it).
        foreach (['password-reset' => 5, 'register' => 5, 'verify-email' => 6, 'sso' => 10] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($request->ip()));
        }

        // Reject browser tokens issued by earlier releases. Keep separately issued API tokens.
        Sanctum::authenticateAccessTokensUsing(
            fn ($accessToken, bool $isValid) => $isValid
                && $accessToken->name !== 'auth_token' && (bool) $accessToken->tokenable?->active
        );

        Queue::failing(fn (JobFailed $event) => SecurityLog::record(null, 'queue_failed', 'failed'));

        // Ticket titles and names are user input: keep them from being read as
        // Markdown links or HTML when they are placed into notification emails.
        Markdown::withSecuredEncoding();
    }
}
