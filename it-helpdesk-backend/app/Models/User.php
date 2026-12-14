<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    private const IT_ROLES = ['admin', 'it_staff'];

    protected $fillable = [
        'name', 'email', 'password', 'microsoft_id',
        'avatar', 'role', 'department_id', 'locale', 'active',
    ];

    protected $hidden = ['password', 'remember_token', 'google_id', 'microsoft_id', 'session_version'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'active' => 'boolean',
            'session_version' => 'integer',
            'email_verified_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function createdTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'created_by');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to');
    }

    public function assignedAssets(): HasMany
    {
        return $this->hasMany(Asset::class, 'assigned_to');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isItStaff(): bool
    {
        return in_array($this->role, self::IT_ROLES, true);
    }

    public static function ticketAssignees(): Builder
    {
        return static::query()->where('active', true)->whereIn('role', self::IT_ROLES);
    }

    /** Also invalidate concurrent requests that save their session after a reset. */
    public function revokeSessions(): void
    {
        $this->increment('session_version');
        $this->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $this->id)->delete();
        }
    }

    public function sendPasswordResetNotification($token): void
    {
        $frontend = rtrim(config('app.frontend_url', 'http://localhost:5173'), '/');
        $url = $frontend . '/reset-password#' . http_build_query(['token' => $token, 'email' => $this->email]);
        $this->notify(new ResetPasswordNotification($url));
    }
}
