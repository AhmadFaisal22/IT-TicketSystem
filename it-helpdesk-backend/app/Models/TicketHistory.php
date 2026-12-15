<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketHistory extends Model
{
    public $timestamps = false;

    public const ASSIGNMENT_DETAILS = ['old_assignee_id', 'new_assignee_id', 'reason'];

    protected $fillable = [
        'ticket_id', 'user_id', 'action', 'field', 'old_value', 'new_value', 'created_at',
        ...self::ASSIGNMENT_DETAILS,
    ];

    // Only explicitly authorized staff responses may include internal reasons.
    protected $hidden = self::ASSIGNMENT_DETAILS;

    protected $casts = ['created_at' => 'datetime'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
