<?php

declare(strict_types=1);

namespace App\Scheduler;

interface ProcessRunner
{
    /** @param non-empty-list<string> $command */
    public function run(array $command, int $timeoutSeconds): ?int;
}
