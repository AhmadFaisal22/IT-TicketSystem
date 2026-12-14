<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\TransientToken;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    /**
     * Microsoft sign-in is optional, and it only exists once it is locked to
     * one tenant. "common" and the other shared endpoints accept any Microsoft
     * account, so they count as not configured.
     */
    public static function microsoftEnabled(): bool
    {
        $azure = (array) config('services.azure');
        $tenant = Str::lower(trim((string) ($azure['tenant'] ?? '')));

        return filled($azure['client_id'] ?? null)
            && filled($azure['client_secret'] ?? null)
            && $tenant !== ''
            && !in_array($tenant, ['common', 'organizations', 'consumers'], true);
    }

    /** Lets the sign-in page decide whether to show the Microsoft button. */
    public function providers(): JsonResponse
    {
        return response()->json(['microsoft' => self::microsoftEnabled()]);
    }

    public function redirectToMicrosoft(Request $request): JsonResponse
    {
        abort_unless(self::microsoftEnabled(), 404);

        abort_unless($request->hasSession(), 419);
        $data = $request->validate([
            'state' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/'],
        ]);

        $request->session()->put('helpdesk.microsoft', [
            'state' => hash('sha256', $data['state']),
            'expires' => now()->addMinutes(10)->getTimestamp(),
        ]);
        $url = Socialite::driver('azure')->stateless()
            ->with(['state' => $data['state']])
            ->redirect()
            ->getTargetUrl();

        return response()->json(['url' => $url]);
    }

    public function handleMicrosoftCallback(Request $request): JsonResponse
    {
        abort_unless(self::microsoftEnabled(), 404);
        abort_unless($request->hasSession(), 419);
        $data = $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string', 'max:128'],
        ]);
        $pending = $request->session()->pull('helpdesk.microsoft');
        if (!$pending || $pending['expires'] <= now()->getTimestamp()
            || !hash_equals($pending['state'], hash('sha256', $data['state']))) {
            SecurityLog::record($request, 'microsoft_login', 'blocked');
            return response()->json(['message' => 'Please start Microsoft sign-in again.'], 422);
        }

        try {
            $account = Socialite::driver('azure')->stateless()->user();
        } catch (\Throwable $e) {
            // A reused, expired or made-up code: nothing to sign in with.
            Log::warning('Microsoft sign-in failed', ['exception_type' => $e::class]);
            SecurityLog::record($request, 'microsoft_login', 'failed');

            return response()->json(['message' => 'Microsoft sign-in could not be completed. Please try again.'], 422);
        }

        $email = $this->companyEmail($account);
        if ($email === null) {
            SecurityLog::record($request, 'microsoft_login', 'blocked');
            return response()->json(['message' => 'This Microsoft account is not allowed to sign in here.'], 403);
        }

        $microsoftId = (string) $account->getId();
        $user = User::where('microsoft_id', $microsoftId)->first()
            ?? User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user && filled($user->microsoft_id) && $user->microsoft_id !== $microsoftId) {
            SecurityLog::record($request, 'microsoft_login', 'blocked', target: $user);
            // The address now belongs to a different Microsoft account (for
            // example it was reissued). An admin has to decide who owns it.
            return response()->json(['message' => 'This email is linked to another Microsoft account. Please contact IT.'], 403);
        }

        if ($user && !$user->active) {
            SecurityLog::record($request, 'microsoft_login', 'blocked', target: $user);
            return response()->json(['message' => 'Account is disabled.'], 403);
        }

        $user ??= new User([
            'name'   => $account->getName() ?: Str::before($email, '@'),
            'email'  => $email,
            'active' => true,
        ]);

        // Microsoft has already proved the address, so the account counts as
        // verified. Neither field is mass-assignable.
        $user->forceFill([
            'microsoft_id'      => $microsoftId,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        return $this->startSession($request, $user->refresh(), 'microsoft_login');
    }

    /**
     * The account's address on one of the company's email domains, or null.
     * The mailbox address is preferred over the sign-in name; guests of the
     * tenant have neither on a company domain and are turned away.
     */
    private function companyEmail(SocialiteUser $account): ?string
    {
        $raw = (array) $account->getRaw();
        $domains = array_map(fn ($d) => '@' . Str::lower($d), (array) config('app.registration_domains', []));

        foreach ([$raw['mail'] ?? null, $raw['userPrincipalName'] ?? null, $account->getEmail()] as $candidate) {
            $email = Str::lower(trim((string) $candidate));

            if ($email !== '' && Str::endsWith($email, $domains)) {
                return $email;
            }
        }

        return null;
    }

    public function login(Request $request): JsonResponse
    {
        abort_unless($request->hasSession(), 419);
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            SecurityLog::record($request, 'login', 'failed', target: $user);
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        if (is_null($user->email_verified_at)) {
            SecurityLog::record($request, 'login', 'blocked', target: $user);
            return response()->json([
                'message' => 'Please verify your email address before signing in. Check your inbox for the verification link.',
            ], 403);
        }

        if (!$user->active) {
            SecurityLog::record($request, 'login', 'blocked', target: $user);
            return response()->json(['message' => 'Account is disabled.'], 403);
        }

        return $this->startSession($request, $user, 'login');
    }

    private function startSession(Request $request, User $user, string $action): JsonResponse
    {
        // Laravel's session guard rotates the session id and CSRF token on login.
        Auth::guard('web')->login($user);
        $request->session()->put('helpdesk.version', $user->session_version);
        $request->session()->put('helpdesk.active_at', now()->timestamp);
        SecurityLog::record($request, $action, actor: $user);

        return response()->json(['user' => $user->load('department')]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($request->user()->load('department'));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        if ($token instanceof TransientToken) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            $token->delete();
        }
        SecurityLog::record($request, 'logout', actor: $user);

        return response()->json(['message' => 'Logged out']);
    }

    public function updateLocale(Request $request): JsonResponse
    {
        $request->validate(['locale' => 'required|in:en,zh']);
        $request->user()->update(['locale' => $request->locale]);
        return response()->json(['locale' => $request->locale]);
    }

    /** A new SSO user may have no department. Later changes require an admin. */
    public function completeDepartment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('active', true)],
        ]);

        $user = $request->user();
        $changed = User::whereKey($user->id)->whereNull('department_id')->where('active', true)
            ->update(['department_id' => $data['department_id']]);
        abort_unless($changed === 1, 409, 'Your department is already set. Ask an administrator to change it.');
        SecurityLog::record($request, 'department_changed', actor: $user);

        return response()->json($user->refresh()->load('department'));
    }
}
