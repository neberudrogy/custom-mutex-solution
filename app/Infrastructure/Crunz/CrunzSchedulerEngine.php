<?php

declare(strict_types=1);

namespace App\Infrastructure\Crunz;

use App\Scheduler\SchedulerEngine;
use App\Scheduler\TaskRegistry;
use Crunz\Schedule;

final readonly class CrunzSchedulerEngine implements SchedulerEngine
{
    public function __construct(private Schedule $schedule, private string $artisanPath) {}

    public function register(TaskRegistry $tasks): void
    {
        foreach ($tasks->all() as $task) {
            $this->schedule
                ->run(escapeshellarg(PHP_BINARY).' '.escapeshellarg($this->artisanPath).' scheduler:run-task '.escapeshellarg($task->id))
                ->cron($task->cron)
                ->timezone($task->timezone)
                ->description($task->description);
        }
    }
}
