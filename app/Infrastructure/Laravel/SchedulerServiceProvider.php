<?php

declare(strict_types=1);

namespace App\Infrastructure\Laravel;

use App\Mutex\Mutex;
use App\Scheduler\ProcessRunner;
use App\Scheduler\TaskRegistry;
use App\Tasks\DemoTasks;
use App\Tasks\MaintenanceTasks;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class SchedulerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Mutex::class, fn (): Mutex => new DatabaseMutex(DB::connection()));
        $this->app->bind(ProcessRunner::class, fn (): ProcessRunner => new SymfonyProcessRunner(base_path()));
        $this->app->singleton(TaskRegistry::class, fn (): TaskRegistry => new TaskRegistry([...DemoTasks::all(), ...MaintenanceTasks::all()]));
    }

    public function boot(): void
    {
        $this->commands([RunTaskCommand::class, DeleteExpiredLocksCommand::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            (new LaravelSchedulerEngine($schedule))->register($this->app->make(TaskRegistry::class));
        });
    }
}
