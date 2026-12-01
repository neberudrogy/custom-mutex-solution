<?php

declare(strict_types=1);

namespace App\Infrastructure\Laravel;

use App\Scheduler\ProcessRunner;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final readonly class SymfonyProcessRunner implements ProcessRunner
{
    public function __construct(private string $workingDirectory) {}

    public function run(array $command, int $timeoutSeconds): ?int
    {
        $process = new Process($command, $this->workingDirectory, timeout: $timeoutSeconds);

        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, new SignalForwarder($process));
        pcntl_signal(SIGINT, new SignalForwarder($process));

        try {
            $process->start();

            foreach ($process->getIterator() as $output) {
                @fwrite(STDOUT, $output);
            }

            return $process->wait();
        } catch (ProcessTimedOutException) {
            return null;
        } catch (ProcessSignaledException $e) {
            return 128 + $e->getSignal();
        }
    }
}
