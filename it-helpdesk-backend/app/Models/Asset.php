<?php

namespace App\Models;

use App\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Asset extends Model
{
    use HasFactory;
    use HasOptimisticLock;

    private bool $needsTag = false;

    protected $fillable = [
        'asset_tag', 'last_name', 'first_name', 'name', 'category', 'manufacturer', 'model',
        'serial_number', 'status', 'assigned_to', 'department_id',
        'location', 'assign_date', 'purchase_cost', 'purchase_link', 'warranty_expiry', 'notes',
    ];

    // assign_date is stored as a plain Y-m-d string (set automatically on assign).
    protected $casts = [
        'warranty_expiry' => 'date',
        'purchase_cost' => 'decimal:2',
        'version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Asset $asset) {
            if (blank($asset->asset_tag)) {
                $asset->needsTag = true;
                $asset->asset_tag = 'pending-'.Str::uuid();
            }
        });

        static::created(function (Asset $asset) {
            if (!$asset->needsTag) {
                return;
            }

            // The database allocates an independent id for each concurrent insert.
            // Keep manually assigned tags, including ones in the automatic range.
            $base = 'AST-'.str_pad((string) $asset->id, 5, '0', STR_PAD_LEFT);
            $tag = $base;
            for ($n = 1; static::where('asset_tag', $tag)->exists(); $n++) {
                $tag = $base.'-'.$n;
            }
            $asset->asset_tag = $tag;
            $asset->saveQuietly();
            $asset->needsTag = false;
        });
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(AssetHistory::class)->orderByDesc('created_at');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function logHistory(int $userId, string $action, ?string $field = null, ?string $old = null, ?string $new = null): void
    {
        $this->histories()->create([
            'user_id'    => $userId,
            'action'     => $action,
            'field'      => $field,
            'old_value'  => $old,
            'new_value'  => $new,
            'created_at' => now(),
        ]);
    }
}
