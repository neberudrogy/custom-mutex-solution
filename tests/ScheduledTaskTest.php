<?php

declare(strict_types=1);

namespace Tests;

use App\Scheduler\ScheduledTask;
use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ScheduledTaskTest extends TestCase
{
    #[TestWith([''])]
    #[TestWith(['Upper'])]
    #[TestWith(['a:b'])]
    #[TestWith(['--force'])]
    #[TestWith(["a\n"])]
    public function test_invalid_id_is_rejected(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ScheduledTask($id, '* * * * *', ['ls']);
    }

    #[TestWith(['* * * *'])]
    #[TestWith(['60 * * * *'])]
    #[TestWith(['nonsense'])]
    public function test_invalid_cron_is_rejected(string $cron): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ScheduledTask('demo', $cron, ['ls']);
    }

    public function test_invalid_timeout_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ScheduledTask('demo', '* * * * *', ['ls'], timeoutSeconds: 0);
    }

    public function test_invalid_time_zone_is_rejected(): void
    {
        $this->expectException(Exception::class);

        new ScheduledTask('demo', '* * * * *', ['ls'], timezone: 'Mars/Phobos');
    }

    #[TestWith(['2026-07-01T06:00:00Z'])]
    #[TestWith(['2026-07-01T06:07:59Z'])]
    #[TestWith(['2026-07-01T08:07:59+02:00'])]
    public function test_slot_is_the_last_planned_time_in_utc(string $now): void
    {
        $task = new ScheduledTask('demo', '0 8 * * *', ['ls'], timezone: 'Europe/Prague');

        self::assertSame('slot:demo:202607010600', $task->slotLockKey(new DateTimeImmutable($now)));
    }

    public function test_hour_repeated_by_the_clock_change_has_two_slots(): void
    {
        $task = new ScheduledTask('demo', '30 2 * * *', ['ls'], timezone: 'Europe/Prague');

        self::assertSame('slot:demo:202610250030', $task->slotLockKey(new DateTimeImmutable('2026-10-25T00:30:05Z')));
        self::assertSame('slot:demo:202610250130', $task->slotLockKey(new DateTimeImmutable('2026-10-25T01:30:05Z')));
    }

    public function test_overlap_lock_is_global_unless_the_task_runs_on_every_server(): void
    {
        self::assertSame('task:demo', (new ScheduledTask('demo', '@daily', ['ls']))->overlapLockKey('web-1'));
        self::assertSame('task:demo:web-1', (new ScheduledTask('demo', '@daily', ['ls'], everyServer: true))->overlapLockKey('web-1'));
    }
}
