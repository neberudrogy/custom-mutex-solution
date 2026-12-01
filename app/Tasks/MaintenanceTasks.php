<?php

declare(strict_types=1);

namespace App\Tasks;

use App\Scheduler\ScheduledTask;

final class MaintenanceTasks
{
    /** @return list<ScheduledTask> */
    public static function all(): array
    {
        return [
            new ScheduledTask('locks.delete-expired', '0 3 * * *', [PHP_BINARY, 'artisan', 'scheduler:delete-expired-locks'], description: 'Deletes expired locks'),
        ];
    }
}
