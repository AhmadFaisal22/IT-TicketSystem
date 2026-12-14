<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TicketAssignee implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!User::ticketAssignees()->whereKey($value)->exists()) {
            $fail('Select an active IT staff member or administrator.');
        }
    }
}
