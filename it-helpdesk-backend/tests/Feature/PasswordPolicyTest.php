<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * One rule everywhere a password is chosen: at least 8 characters, with
 * letters and numbers, at least one uppercase letter and at least one symbol.
 */
class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    public static function weakPasswords(): array
    {
        return [
            'too short' => ['Ab1!xyz'],
            'no number' => ['Abcdefghij!'],
            'no letter' => ['1234567890!'],
            'no uppercase letter' => ['abcdefghi1!'],
            'no symbol' => ['Abcdefghi12'],
        ];
    }

    private function resetWith(User $user, string $password)
    {
        return $this->postJson('/api/auth/reset-password', [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('weakPasswords')]
    public function test_password_reset_refuses_weak_passwords(string $password): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->resetWith($user, $password)->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_password_reset_accepts_a_password_that_meets_the_policy(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->resetWith($user, 'Abcdef1!')->assertOk();
    }

    public function test_the_refusal_says_what_is_missing(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $message = $this->resetWith($user, 'abcdefghi1!')->json('errors.password.0');

        $this->assertStringContainsString('uppercase', $message);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('weakPasswords')]
    public function test_admin_cannot_give_a_new_user_a_weak_password(string $password): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]));

        $this->postJson('/api/users', [
            'name' => 'New Hire', 'email' => 'new.hire@example.com', 'password' => $password, 'role' => 'user',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('weakPasswords')]
    public function test_admin_cannot_change_a_password_to_a_weak_one(string $password): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]));
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->putJson("/api/users/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'role' => 'user', 'password' => $password,
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }
}
