<?php

declare(strict_types=1);

namespace App\Scheduler;

use App\Mutex\Lock;
use App\Mutex\Mutex;
use App\Mutex\MutexUnavailable;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class TaskRunner
{
    private const int SLOT_LOCK_TTL_SECONDS = 3_600;

    private const int OVERLAP_LOCK_RESERVE_SECONDS = 60;

    private const int EXIT_CODE_TIMED_OUT = 124;

    private const int EXIT_CODE_MUTEX_UNAVAILABLE = 69;

    public function __construct(
        private Mutex $mutex,
        private ProcessRunner $processes,
        private LoggerInterface $logger,
    ) {}

    public function run(ScheduledTask $task, DateTimeImmutable $now, bool $force = false): RunResult
    {
        $result = $this->runUnderLocks($task, $now, $force);

        $this->logger->log($result->exitCode === 0 ? 'info' : 'error', 'Task {task}: {status}', [
            'task' => $task->id,
            'status' => $result->status->name,
            'exit_code' => $result->exitCode,
        ]);

        return $result;
    }

    private function runUnderLocks(ScheduledTask $task, DateTimeImmutable $now, bool $force): RunResult
    {
        $lock = null;

        try {
            if (! $task->everyServer && ! $force && $this->mutex->tryAcquire($task->slotLockKey($now), self::SLOT_LOCK_TTL_SECONDS) === null) {
                return new RunResult(RunStatus::SkippedSlotTaken, 0);
            }

            if (! $task->allowOverlap) {
                $lock = $this->mutex->tryAcquire($task->overlapLockKey(php_uname('n')), $task->timeoutSeconds + self::OVERLAP_LOCK_RESERVE_SECONDS);

                if ($lock === null) {
                    return new RunResult(RunStatus::SkippedOverlap, 0);
                }
            }
        } catch (MutexUnavailable $e) {
            $this->logger->error('Locks are unavailable.', ['exception' => $e]);

            return new RunResult(RunStatus::MutexUnavailable, self::EXIT_CODE_MUTEX_UNAVAILABLE);
        }

        try {
            $exitCode = $this->processes->run($task->command, $task->timeoutSeconds);
        } finally {
            $this->releaseOverlapLock($lock);
        }

        return match ($exitCode) {
            0 => new RunResult(RunStatus::Succeeded, 0),
            null => new RunResult(RunStatus::TimedOut, self::EXIT_CODE_TIMED_OUT),
            default => new RunResult(RunStatus::Failed, $exitCode),
        };
    }

    private function releaseOverlapLock(?Lock $lock): void
    {
        try {
            if ($lock !== null) {
                $this->mutex->release($lock);
            }
        } catch (MutexUnavailable $e) {
            $this->logger->warning('Lock could not be released and will expire.', ['exception' => $e]);
        }
    }
}
