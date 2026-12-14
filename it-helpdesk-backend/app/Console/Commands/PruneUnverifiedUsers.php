<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneUnverifiedUsers extends Command
{
    protected $signature = 'helpdesk:prune-unverified {--hours=24 : Age after which a pending sign-up is removed}';

    protected $description = 'Delete sign-ups whose email link was never used';

    public function handle(): int
    {
        // Only rows the sign-up form created and nobody finished: unverified,
        // no password, and nothing else pointing at them. Unverified rows
        // that do have a password predate this flow and are left for an
        // administrator to look at.
        $stale = User::query()
            ->where('active', true) // Keep administrator-disabled accounts blocked.
            ->whereNull('email_verified_at')
            ->whereNull('password')
            ->where('created_at', '<', now()->subHours((int) $this->option('hours')))
            ->whereDoesntHave('assignedAssets')
            ->whereDoesntHave('assignedTickets')
            ->whereDoesntHave('createdTickets')
            ->whereDoesntHave('comments')
            ->get();

        foreach ($stale as $user) {
            DB::table('email_verification_tokens')->where('email', $user->email)->delete();
            $user->delete();
        }

        $this->info("Removed {$stale->count()} unverified sign-up(s).");

        return self::SUCCESS;
    }
}
