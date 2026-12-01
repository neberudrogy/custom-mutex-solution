<?php

declare(strict_types=1);

namespace App\Infrastructure\Laravel;

use App\Scheduler\TaskRegistry;
use App\Scheduler\TaskRunner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class RunTaskCommand extends Command
{
    protected $signature = 'scheduler:run-task {id} {--force : Run even if this slot has already been run}';

    protected $description = 'Run a scheduled task under its locks';

    public function handle(TaskRegistry $tasks, TaskRunner $runner): int
    {
        $task = $tasks->get($this->argument('id'));
        $result = $runner->run($task, CarbonImmutable::now(), $this->option('force'));

        $this->line("{$task->id}: {$result->status->name}");

        return $result->exitCode;
    }
}
