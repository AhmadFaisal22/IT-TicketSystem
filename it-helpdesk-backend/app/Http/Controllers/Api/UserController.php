<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::with('department')->orderBy('name');

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }
        if ($request->filled('search')) {
            $like = '%' . mb_strtolower(trim($request->search)) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            });
        }

        return response()->json($query->paginate(50));
    }

    public function itStaff(): JsonResponse
    {
        // Tickets are assigned by role (it_staff/admin), whatever department they sit in.
        return response()->json(
            User::ticketAssignees()
                ->orderBy('name')
                ->get(['id', 'name', 'avatar'])
        );
    }

    /** Search active users for asset assignment (IT staff only). */
    public function assignable(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search'      => 'nullable|string|max:100',
            'limit'       => 'nullable|integer|min:1|max:50',
            'selected_id' => 'nullable|integer|exists:users,id',
        ]);

        $limit = (int) ($data['limit'] ?? 25);
        $search = trim((string) ($data['search'] ?? ''));

        $query = User::where('active', true);

        if ($search !== '') {
            $like = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(role) LIKE ?', [$like]);
            });
        }

        $users = $query
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'email', 'role', 'avatar']);

        if (!empty($data['selected_id']) && !$users->contains('id', (int) $data['selected_id'])) {
            $selectedUser = User::where('active', true)
                ->whereKey($data['selected_id'])
                ->first(['id', 'name', 'email', 'role', 'avatar']);

            if ($selectedUser) {
                $users->prepend($selectedUser);
            }
        }

        return response()->json($users->values());
    }

    public function toggleActive(Request $request, User $user): JsonResponse
    {
        DB::transaction(function () use ($user) {
            $user->update(['active' => !$user->active]);
            if (!$user->active) {
                $this->revokeAccess($user);
            }
        });
        SecurityLog::record($request, $user->active ? 'user_enabled' : 'user_disabled', actor: $request->user(), target: $user);

        return response()->json($user);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'email'         => 'required|email|unique:users,email',
            'password'      => ['required', 'string', Password::defaults()],
            'role'          => 'required|in:admin,it_staff,user',
            'department_id' => 'nullable|exists:departments,id',
        ]);

        $user = new User([
            'name'          => $data['name'],
            'email'         => $data['email'],
            'password'      => Hash::make($data['password']),
            'role'          => $data['role'],
            'department_id' => $data['department_id'] ?? null,
            'active'        => true,
        ]);
        // Admin-created accounts are trusted, so no self-verification step.
        // email_verified_at is not mass-assignable and has to be set explicitly.
        $user->forceFill(['email_verified_at' => now()])->save();
        SecurityLog::record($request, 'user_created', actor: $request->user(), target: $user);

        return response()->json($user->load('department'), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'email'         => 'required|email|unique:users,email,' . $user->id,
            'password'      => ['nullable', 'string', Password::defaults()],
            'role'          => 'required|in:admin,it_staff,user',
            'department_id' => 'nullable|exists:departments,id',
        ]);

        $updateData = [
            'name'          => $data['name'],
            'email'         => $data['email'],
            'role'          => $data['role'],
        ];

        if (array_key_exists('department_id', $data)) {
            $updateData['department_id'] = $data['department_id'];
        }

        if (!empty($data['password'])) {
            $updateData['password'] = Hash::make($data['password']);
        }

        $previousRole = $user->role;
        DB::transaction(function () use ($user, $updateData) {
            if (isset($updateData['password']) || $updateData['email'] !== $user->email) {
                $this->revokeAccess($user);
            } elseif ($updateData['role'] !== $user->role) {
                $user->revokeSessions();
            }
            $user->update($updateData);
        });

        foreach (['role' => 'role_changed', 'department_id' => 'department_changed', 'email' => 'email_changed', 'password' => 'password_changed'] as $field => $action) {
            if ($user->wasChanged($field)) {
                SecurityLog::record($request, $action, actor: $request->user(), target: $user,
                    previousRole: $field === 'role' ? $previousRole : null);
            }
        }

        return response()->json($user->load('department'));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        abort_if($user->id === $request->user()->id, 422, 'Cannot delete your own account.');

        DB::transaction(function () use ($user) {
            $this->revokeAccess($user);
            $user->delete();
        });
        SecurityLog::record($request, 'user_deleted', actor: $request->user(), target: $user);

        return response()->json(['message' => 'User deleted.']);
    }

    /** Revoke links under the original email before it can be used again. */
    private function revokeAccess(User $user): void
    {
        $user->revokeSessions();
        PasswordBroker::deleteToken($user);
        DB::table('email_verification_tokens')->where('email', $user->email)->delete();
    }
}
