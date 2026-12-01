<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Scheduler\ProcessRunner;
use Throwable;

final class FakeProcessRunner implements ProcessRunner
{
    /** @var list<array{list<string>, int}> */
    public array $runs = [];

    /** @var array<string, int> */
    public array $heldWhileRunning = [];

    public ?int $exitCode = 0;

    public ?Throwable $exception = null;

    public bool $takesMutexDown = false;

    public function __construct(private readonly InMemoryMutex $mutex) {}

    public function run(array $command, int $timeoutSeconds): ?int
    {
        $this->runs[] = [$command, $timeoutSeconds];
        $this->heldWhileRunning = $this->mutex->held;
        $this->mutex->isDown = $this->takesMutexDown;

        return $this->exception === null ? $this->exitCode : throw $this->exception;
    }
}
