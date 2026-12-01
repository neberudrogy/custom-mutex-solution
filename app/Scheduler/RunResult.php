<?php

declare(strict_types=1);

namespace App\Scheduler;

final readonly class RunResult
{
    public function __construct(public RunStatus $status, public int $exitCode) {}
}
