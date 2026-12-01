<?php

declare(strict_types=1);

namespace Tests;

use App\Infrastructure\Laravel\SymfonyProcessRunner;
use PHPUnit\Framework\TestCase;

final class SymfonyProcessRunnerTest extends TestCase
{
    public function test_exit_code(): void
    {
        self::assertSame(3, $this->runPhpCode('exit(3);'));
    }

    public function test_working_directory(): void
    {
        self::assertSame(0, $this->runPhpCode('exit(getcwd() === "/tmp" ? 0 : 1);'));
    }

    public function test_process_is_killed_after_the_timeout(): void
    {
        $startedAt = microtime(true);

        self::assertNull($this->runPhpCode('pcntl_signal(SIGTERM, SIG_IGN); sleep(30);', timeout: 1));
        self::assertLessThan(5, microtime(true) - $startedAt);
    }

    public function test_process_killed_by_a_signal_is_reported_as_the_shell_does(): void
    {
        self::assertSame(128 + SIGKILL, $this->runPhpCode('posix_kill(getmypid(), SIGKILL);'));
    }

    public function test_missing_program_is_a_failure(): void
    {
        self::assertNotContains((new SymfonyProcessRunner('/tmp'))->run(['/nonexistent/program'], 5), [0, null]);
    }

    private function runPhpCode(string $code, int $timeout = 10): ?int
    {
        return (new SymfonyProcessRunner('/tmp'))->run([PHP_BINARY, '-r', $code], $timeout);
    }
}
