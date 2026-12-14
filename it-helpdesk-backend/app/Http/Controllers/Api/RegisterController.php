<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Self-registration in two steps:
 *   1. register()    — name, email, department. Creates a pending account
 *                      with no password and emails a link.
 *   2. verifyEmail() — the link's token plus the password the person chooses.
 *
 * The password is set in step 2 on purpose: only someone who can read the
 * mailbox may decide it. If it were taken in step 1, anyone could sign up
 * with a colleague's address and wait for them to click "verify".
 */
class RegisterController extends Controller
{
    /** Verification links are valid for this many minutes. */
    private const TOKEN_TTL_MINUTES = 60;

    private const INVALID_LINK = 'This verification link is invalid or has expired.';

    /** Email domains allowed to self-register, e.g. ['segsolar.com', 'helpdesk.local']. */
    private function allowedDomains(): array
    {
        return (array) config('app.registration_domains', ['segsolar.com']);
    }

    /**
     * Public department list + allowed email domains for the registration form (no auth).
     */
    public function departments(): JsonResponse
    {
        $departments = Department::where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'name_zh']);

        return response()->json([
            'departments' => $departments,
            'domains'     => $this->allowedDomains(),
        ]);
    }

    /**
     * Step 1. Creates (or refreshes) a pending account and emails the link.
     * The answer is the same whether or not the address already has an
     * account, so the form cannot be used to find out who is registered.
     */
    public function register(Request $request): JsonResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $endsWith = 'ends_with:' . implode(',', array_map(fn ($d) => '@' . $d, $this->allowedDomains()));

        $data = $request->validate([
            'name'          => 'required|string|max:100',
            'email'         => ['required', 'email', $endsWith],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('active', true)],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (!$user || ($user->active && is_null($user->email_verified_at))) {
            $user ??= new User(['email' => $data['email'], 'role' => 'user', 'active' => true]);
            $user->fill(['name' => $data['name'], 'department_id' => $data['department_id']]);
            // Whatever password an earlier sign-up attempt left behind is dropped.
            $user->forceFill(['password' => null, 'email_verified_at' => null])->save();

            $this->sendVerificationLink($user);
        }

        return response()->json([
            'message' => 'If this address can be registered, we have sent it a link to finish setting up the account.',
        ], 201);
    }

    /**
     * Step 2. Confirms the emailed token and sets the account's password.
     */
    public function verifyEmail(Request $request): JsonResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'token'    => 'required|string',
            'email'    => 'required|email',
            'password' => ['required', 'string', 'confirmed', 'regex:/^\S+$/', Password::defaults()],
        ], [
            'password.regex' => 'Password must not contain spaces.',
        ]);

        $user = User::where('email', $data['email'])->first();
        $record = DB::table('email_verification_tokens')->where('email', $data['email'])->first();

        // A verified account never passes through here again: its password
        // can only change through sign-in or the reset-password flow.
        if (!$user || !$user->active || $user->email_verified_at || !$record || !Hash::check($data['token'], $record->token)) {
            return response()->json(['message' => self::INVALID_LINK], 422);
        }

        if (Carbon::parse($record->created_at)->addMinutes(self::TOKEN_TTL_MINUTES)->isPast()) {
            DB::table('email_verification_tokens')->where('email', $data['email'])->delete();

            return response()->json(['message' => self::INVALID_LINK], 422);
        }

        $user->forceFill([
            'password' => $data['password'], // hashed via model cast
            'email_verified_at' => now(),
        ])->save();
        DB::table('email_verification_tokens')->where('email', $data['email'])->delete();

        SecurityLog::record($request, 'email_verified', actor: $user);

        return response()->json(['message' => 'Your account is ready. You can now sign in.']);
    }

    /**
     * Issue a fresh token and email the verification link.
     */
    private function sendVerificationLink(User $user): void
    {
        $plainToken = Str::random(64);

        DB::table('email_verification_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($plainToken), 'created_at' => now()],
        );

        $frontend = rtrim(config('app.frontend_url', 'http://localhost:5173'), '/');
        // Keep the secret out of the initial HTTP request and proxy access logs.
        $url = $frontend . '/verify-email#' . http_build_query(['token' => $plainToken, 'email' => $user->email]);

        $user->notify(new VerifyEmailNotification($url));
    }
}
