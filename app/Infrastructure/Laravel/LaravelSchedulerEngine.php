<?php

declare(strict_types=1);

namespace App\Infrastructure\Laravel;

use App\Scheduler\SchedulerEngine;
use App\Scheduler\TaskRegistry;
use Illuminate\Console\Scheduling\Schedule;

final readonly class LaravelSchedulerEngine implements SchedulerEngine
{
    public function __construct(private Schedule $schedule) {}

    public function register(TaskRegistry $tasks): void
    {
        foreach ($tasks->all() as $task) {
            $this->schedule
                ->command(RunTaskCommand::class, [$task->id])
                ->cron($task->cron)
                ->timezone($task->timezone)
                ->description($task->description)
                ->runInBackground();
        }
    }
}
