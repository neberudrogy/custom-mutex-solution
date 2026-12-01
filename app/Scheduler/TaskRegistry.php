<?php

declare(strict_types=1);

namespace App\Scheduler;

use InvalidArgumentException;

final readonly class TaskRegistry
{
    /** @param list<ScheduledTask> $tasks */
    public function __construct(private array $tasks)
    {
        $ids = array_column($tasks, 'id');

        if (count(array_unique($ids)) !== count($ids)) {
            throw new InvalidArgumentException('Task ids must be unique, locks are derived from them.');
        }
    }

    /** @return list<ScheduledTask> */
    public function all(): array
    {
        return $this->tasks;
    }

    public function get(string $id): ScheduledTask
    {
        foreach ($this->tasks as $task) {
            if ($task->id === $id) {
                return $task;
            }
        }

        throw new InvalidArgumentException("Task \"{$id}\" is not registered.");
    }
}
