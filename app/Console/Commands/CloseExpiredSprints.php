<?php

namespace App\Console\Commands;

use App\Services\TaskMonitoring\SprintService;
use Illuminate\Console\Command;

class CloseExpiredSprints extends Command
{
    protected $signature = 'task-monitoring:close-expired-sprints';

    protected $description = 'Close running sprints that passed their end date and time and return unfinished issues to the backlog';

    public function handle(SprintService $sprints): int
    {
        $closed = $sprints->closeExpired();

        if ($closed > 0) {
            $this->info("Closed {$closed} expired sprint(s).");
        }

        return self::SUCCESS;
    }
}
