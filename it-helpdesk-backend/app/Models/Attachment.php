<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Attachment extends Model
{
    protected $fillable = ['user_id', 'filename', 'original_name', 'mime_type', 'size', 'path'];

    protected $appends = ['url'];

    /** Storage location is internal; clients download through `url`. */
    protected $hidden = ['path', 'filename'];

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getUrlAttribute(): string
    {
        return url("/api/attachments/{$this->id}/download");
    }
}
