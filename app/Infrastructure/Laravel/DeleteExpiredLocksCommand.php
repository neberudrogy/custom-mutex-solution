<?php

declare(strict_types=1);

namespace App\Infrastructure\Laravel;

use Illuminate\Console\Command;

final class DeleteExpiredLocksCommand extends Command
{
    protected $signature = 'scheduler:delete-expired-locks';

    protected $description = 'Delete expired locks from the database';

    public function handle(DatabaseMutex $mutex): int
    {
        $this->line("Deleted expired locks: {$mutex->deleteExpiredLocks()}");

        return self::SUCCESS;
    }
}
