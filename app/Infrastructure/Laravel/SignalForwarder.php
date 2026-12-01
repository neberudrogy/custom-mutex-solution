<?php

declare(strict_types=1);

namespace App\Infrastructure\Laravel;

use Symfony\Component\Process\Process;

final readonly class SignalForwarder
{
    public function __construct(private Process $process) {}

    public function __invoke(int $signal): void
    {
        if ($this->process->isRunning()) {
            $this->process->signal($signal);
        }
    }
}
