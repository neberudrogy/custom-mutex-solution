<?php

declare(strict_types=1);

namespace Tests;

use App\Scheduler\RunResult;
use App\Scheduler\RunStatus;
use App\Scheduler\ScheduledTask;
use App\Scheduler\TaskRunner;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Fakes\FakeProcessRunner;
use Tests\Fakes\InMemoryMutex;

final class TaskRunnerTest extends TestCase
{
    private InMemoryMutex $mutex;

    private FakeProcessRunner $processes;

    protected function setUp(): void
    {
        $this->mutex = new InMemoryMutex;
        $this->processes = new FakeProcessRunner($this->mutex);
    }

    public function test_successful_run_holds_the_lock_and_releases_it(): void
    {
        self::assertEquals(new RunResult(RunStatus::Succeeded, 0), $this->runTask($this->task()));
        self::assertSame([[['ls', '-l'], 300]], $this->processes->runs);
        self::assertSame(['slot:demo:202607011015' => 3_600, 'task:demo' => 360], $this->processes->heldWhileRunning);
        self::assertSame(['slot:demo:202607011015'], array_keys($this->mutex->held));
    }

    public function test_exit_code_of_a_failed_task_is_kept(): void
    {
        $this->processes->exitCode = 3;

        self::assertEquals(new RunResult(RunStatus::Failed, 3), $this->runTask($this->task()));
        self::assertArrayNotHasKey('task:demo', $this->mutex->held);
    }

    public function test_timed_out(): void
    {
        $this->processes->exitCode = null;

        self::assertEquals(new RunResult(RunStatus::TimedOut, 124), $this->runTask($this->task()));
        self::assertArrayNotHasKey('task:demo', $this->mutex->held);
    }

    public function test_one_slot_runs_once(): void
    {
        $this->runTask($this->task());

        self::assertEquals(new RunResult(RunStatus::SkippedSlotTaken, 0), $this->runTask($this->task()));
        self::assertCount(1, $this->processes->runs);
        self::assertSame(RunStatus::Succeeded, $this->runTask($this->task(), '2026-07-01T10:16:00Z')->status);
    }

    public function test_overlapping_run_is_skipped(): void
    {
        $this->mutex->tryAcquire('task:demo', 60);

        self::assertEquals(new RunResult(RunStatus::SkippedOverlap, 0), $this->runTask($this->task()));
        self::assertSame([], $this->processes->runs);
        self::assertArrayHasKey('task:demo', $this->mutex->held);
    }

    public function test_overlap_can_be_allowed(): void
    {
        $this->mutex->tryAcquire('task:demo', 60);

        self::assertSame(RunStatus::Succeeded, $this->runTask($this->task(allowOverlap: true))->status);
    }

    public function test_task_for_every_server_takes_no_slot_and_overlaps_only_on_its_own_server(): void
    {
        $this->mutex->tryAcquire('task:demo:another-server', 60);
        $task = $this->task(everyServer: true);

        $statuses = [$this->runTask($task)->status, $this->runTask($task)->status];
        self::assertSame([RunStatus::Succeeded, RunStatus::Succeeded], $statuses);

        $this->mutex->tryAcquire('task:demo:'.php_uname('n'), 60);
        self::assertSame(RunStatus::SkippedOverlap, $this->runTask($task)->status);
    }

    public function test_force_ignores_the_slot_but_not_the_overlap(): void
    {
        $this->runTask($this->task());
        self::assertSame(RunStatus::Succeeded, $this->runTask($this->task(), force: true)->status);

        $this->mutex->tryAcquire('task:demo', 60);
        self::assertSame(RunStatus::SkippedOverlap, $this->runTask($this->task(), force: true)->status);
    }

    public function test_unavailable_mutex_fails_closed(): void
    {
        $this->mutex->isDown = true;

        self::assertEquals(new RunResult(RunStatus::MutexUnavailable, 69), $this->runTask($this->task()));
        self::assertSame([], $this->processes->runs);
    }

    public function test_failing_release_does_not_change_the_result(): void
    {
        $this->processes->takesMutexDown = true;

        self::assertSame(RunStatus::Succeeded, $this->runTask($this->task())->status);
    }

    public function test_lock_is_released_when_the_process_cannot_be_run(): void
    {
        $this->processes->exception = new RuntimeException('no more processes');

        try {
            $this->runTask($this->task());
            self::fail('The exception must not be swallowed.');
        } catch (RuntimeException) {
            self::assertArrayNotHasKey('task:demo', $this->mutex->held);
        }
    }

    private function task(bool $allowOverlap = false, bool $everyServer = false): ScheduledTask
    {
        return new ScheduledTask('demo', '* * * * *', ['ls', '-l'], timeoutSeconds: 300, allowOverlap: $allowOverlap, everyServer: $everyServer);
    }

    private function runTask(ScheduledTask $task, string $now = '2026-07-01T10:15:30Z', bool $force = false): RunResult
    {
        return (new TaskRunner($this->mutex, $this->processes, new NullLogger))->run($task, new DateTimeImmutable($now), $force);
    }
}
