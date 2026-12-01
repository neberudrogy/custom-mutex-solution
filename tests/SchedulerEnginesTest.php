<?php

declare(strict_types=1);

namespace Tests;

use App\Infrastructure\Crunz\CrunzSchedulerEngine;
use App\Infrastructure\Laravel\LaravelSchedulerEngine;
use App\Scheduler\ScheduledTask;
use App\Scheduler\TaskRegistry;
use Carbon\CarbonImmutable;
use Crunz\Schedule as CrunzSchedule;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Scheduling\Schedule as LaravelSchedule;

final class SchedulerEnginesTest extends TestCase
{
    private TaskRegistry $tasks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tasks = new TaskRegistry([
            new ScheduledTask('demo.prague', '0 8 * * *', ['ls'], timezone: 'Europe/Prague', description: 'Morning job'),
            new ScheduledTask('demo.utc', '*/10 * * * *', ['ls']),
        ]);
    }

    public function test_laravel_runs_tasks_at_the_right_minute_of_their_time_zone(): void
    {
        $schedule = new LaravelSchedule;
        (new LaravelSchedulerEngine($schedule))->register($this->tasks);

        self::assertSame(2, $this->dueAt($schedule, '2026-07-01T06:00:00Z'));
        self::assertSame(1, $this->dueAt($schedule, '2026-07-01T08:00:00Z'));
        self::assertSame(0, $this->dueAt($schedule, '2026-07-01T08:01:00Z'));
    }

    public function test_laravel_only_starts_run_task_in_background_and_without_its_own_locks(): void
    {
        $schedule = new LaravelSchedule;
        (new LaravelSchedulerEngine($schedule))->register($this->tasks);
        $event = $schedule->events()[0];

        self::assertStringEndsWith("'artisan' scheduler:run-task 'demo.prague'", (string) $event->command);
        self::assertSame('Morning job', $event->description);
        self::assertTrue($event->runInBackground);
        self::assertFalse($event->withoutOverlapping);
        self::assertFalse($event->onOneServer);
    }

    public function test_laravel_engine_is_wired_into_the_application(): void
    {
        $commands = '';

        foreach ($this->app->make(LaravelSchedule::class)->events() as $event) {
            $commands .= $event->command."\n";
        }

        self::assertStringContainsString("scheduler:run-task 'demo.slow'", $commands);
        self::assertStringContainsString("scheduler:run-task 'locks.delete-expired'", $commands);
    }

    public function test_crunz_only_starts_run_task(): void
    {
        $schedule = new CrunzSchedule;
        (new CrunzSchedulerEngine($schedule, '/my app/artisan'))->register($this->tasks);
        [$prague, $utc] = array_values($schedule->events());

        self::assertSame(escapeshellarg(PHP_BINARY)." '/my app/artisan' scheduler:run-task 'demo.prague'", $prague->getCommand());
        self::assertSame('0 8 * * *', $prague->getExpression());
        self::assertSame('Morning job', $prague->description);
        self::assertSame('*/10 * * * *', $utc->getExpression());
    }

    public function test_crunz_uses_the_time_zone_of_the_task(): void
    {
        $hour = (int) (new DateTimeImmutable('now', new DateTimeZone('Pacific/Kiritimati')))->format('G');
        $nextHour = ($hour + 1) % 24;
        $schedule = new CrunzSchedule;
        (new CrunzSchedulerEngine($schedule, 'artisan'))->register(new TaskRegistry([
            new ScheduledTask('demo', "* {$hour},{$nextHour} * * *", ['ls'], timezone: 'Pacific/Kiritimati'),
        ]));

        self::assertTrue(array_values($schedule->events())[0]->isDue(new DateTimeZone('UTC')));
    }

    private function dueAt(LaravelSchedule $schedule, string $now): int
    {
        CarbonImmutable::setTestNow($now);

        return $schedule->dueEvents($this->app)->count();
    }
}
