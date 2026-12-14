<?php

namespace App\Console\Commands;

use App\Models\SecurityLog;
use Illuminate\Console\Command;

class PruneSecurityLogs extends Command
{
    protected $signature = 'helpdesk:prune-security-logs';

    protected $description = 'Remove security events past the configured retention period';

    public function handle(): int
    {
        $cutoff = now()->subDays(config('app.security_log_days'));
        $removed = 0;
        SecurityLog::where('created_at', '<', $cutoff)
            ->select('id')->chunkById(1000, function ($rows) use (&$removed) {
                $removed += SecurityLog::whereKey($rows->modelKeys())->delete();
            });

        $this->info("Removed {$removed} expired security events.");

        return self::SUCCESS;
    }
}
