<?php

declare(strict_types=1);

namespace App\Scheduler;

interface SchedulerEngine
{
    public function register(TaskRegistry $tasks): void;
}
