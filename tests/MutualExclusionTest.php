<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;

final class MutualExclusionTest extends TestCase
{
    #[TestWith(['sqlite'])]
    #[TestWith(['pgsql'])]
    public function test_only_one_process_holds_the_lock_at_a_time(string $driver): void
    {
        $directory = sys_get_temp_dir().'/mutex-'.bin2hex(random_bytes(6));
        mkdir($directory);
        touch("{$directory}/locks.sqlite");
        file_put_contents("{$directory}/counter", '0');

        $url = $driver === 'sqlite' ? null : (getenv('MUTEX_TEST_PGSQL_URL') ?: self::markTestSkipped('MUTEX_TEST_PGSQL_URL is not set.'));
        $env = ['DB_CONNECTION' => $driver, 'DB_DATABASE' => "{$directory}/locks.sqlite", 'DB_URL' => $url ?? false];
        config(['database.default' => $driver, 'database.connections.sqlite.database' => "{$directory}/locks.sqlite", 'database.connections.pgsql.url' => $url]);
        Artisan::call('migrate:fresh');

        $workers = [];
        for ($i = 0; $i < 6; $i++) {
            $workers[] = $worker = new Process([PHP_BINARY, __DIR__.'/increment_counter.php', "{$directory}/counter", '25'], env: $env);
            $worker->start();
        }

        foreach ($workers as $worker) {
            self::assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
        }
        self::assertSame('150', file_get_contents("{$directory}/counter"));
    }
}
