<?php

declare(strict_types=1);

namespace Tests;

use App\Scheduler\ScheduledTask;
use App\Scheduler\TaskRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;

final class RunTaskCommandTest extends TestCase
{
    private string $database;

    protected function setUp(): void
    {
        parent::setUp();

        $this->database = (string) tempnam(sys_get_temp_dir(), 'locks');
        $this->artisanProcess('migrate', '--force')->mustRun();
    }

    public function test_exit_code_of_the_task_is_returned_and_the_lock_released(): void
    {
        Artisan::call('migrate');
        $this->app->instance(TaskRegistry::class, new TaskRegistry([
            new ScheduledTask('demo', '* * * * *', [PHP_BINARY, '-r', 'exit(3);']),
        ]));

        self::assertSame(3, Artisan::call('scheduler:run-task', ['id' => 'demo', '--force' => true]));
        self::assertSame(0, DB::table('mutex_locks')->count());
    }

    public function test_task_runs_once_per_slot(): void
    {
        CarbonImmutable::setTestNow('2026-07-01T10:15:30Z');
        Artisan::call('migrate');
        $this->app->instance(TaskRegistry::class, new TaskRegistry([
            new ScheduledTask('demo', '* * * * *', [PHP_BINARY, '-r', 'exit(0);']),
        ]));

        self::assertSame(['demo: Succeeded', 'demo: SkippedSlotTaken'], [$this->runDemo(), $this->runDemo()]);
        self::assertSame(['slot:demo:202607011015'], DB::table('mutex_locks')->pluck('lock_key')->all());
    }

    public function test_unknown_task(): void
    {
        self::assertNotSame(0, $this->artisanProcess('scheduler:run-task', 'missing')->run());
    }

    #[TestWith([SIGTERM])]
    #[TestWith([SIGINT])]
    public function test_signal_is_passed_on_to_the_task_and_the_lock_released(int $signal): void
    {
        $run = $this->artisanProcess('scheduler:run-task', 'demo.slow', '--force');
        $run->start();
        for ($deadline = microtime(true) + 10; ! $this->childIsRunning(); usleep(20_000)) {
            self::assertLessThan($deadline, microtime(true), 'The child did not start.');
        }
        self::assertSame(['task:demo.slow'], $this->storedLockKeys());

        $run->signal($signal);

        self::assertSame(128 + $signal, $run->wait(), $run->getErrorOutput());
        self::assertFalse($this->childIsRunning());
        self::assertSame([], $this->storedLockKeys());
    }

    private function runDemo(): string
    {
        Artisan::call('scheduler:run-task', ['id' => 'demo']);

        return trim(Artisan::output());
    }

    private function artisanProcess(string ...$arguments): Process
    {
        return new Process([PHP_BINARY, dirname(__DIR__).'/artisan', ...$arguments], timeout: 30, env: [
            'APP_ENV' => 'local', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->database, 'LOG_CHANNEL' => 'null',
        ]);
    }

    private function childIsRunning(): bool
    {
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $file) {
            if (str_contains((string) @file_get_contents($file), "-r\0sleep(150);")) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function storedLockKeys(): array
    {
        $rows = (new PDO("sqlite:{$this->database}"))->query('SELECT lock_key FROM mutex_locks');

        self::assertNotFalse($rows);
        $keys = [];

        foreach ($rows->fetchAll(PDO::FETCH_COLUMN) as $key) {
            self::assertIsString($key);
            $keys[] = $key;
        }

        return $keys;
    }
}
