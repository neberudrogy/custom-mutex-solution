<?php

declare(strict_types=1);

namespace App\Tasks;

use App\Scheduler\ScheduledTask;

final class DemoTasks
{
    /** @return list<ScheduledTask> */
    public static function all(): array
    {
        return [
            new ScheduledTask('demo.quick', '* * * * *', [PHP_BINARY, 'artisan', 'inspire'], description: 'Runs an artisan command'),
            new ScheduledTask('demo.slow', '*/2 * * * *', [PHP_BINARY, '-r', 'sleep(150);'], timeoutSeconds: 300, description: 'Shows the overlap protection'),
        ];
    }
}
