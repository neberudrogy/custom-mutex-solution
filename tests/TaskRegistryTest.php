<?php

declare(strict_types=1);

namespace Tests;

use App\Scheduler\ScheduledTask;
use App\Scheduler\TaskRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TaskRegistryTest extends TestCase
{
    public function test_tasks_are_found_by_id(): void
    {
        $tasks = [new ScheduledTask('a', '@daily', ['ls']), new ScheduledTask('b', '@daily', ['ls'])];
        $registry = new TaskRegistry($tasks);

        self::assertSame($tasks, $registry->all());
        self::assertSame($tasks[1], $registry->get('b'));
    }

    public function test_unknown_task(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaskRegistry([]))->get('missing');
    }

    public function test_duplicate_id_would_share_locks_and_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TaskRegistry([new ScheduledTask('a', '@daily', ['ls']), new ScheduledTask('a', '@hourly', ['ls'])]);
    }
}
