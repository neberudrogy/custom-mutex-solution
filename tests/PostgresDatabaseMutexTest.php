<?php

declare(strict_types=1);

namespace Tests;

final class PostgresDatabaseMutexTest extends DatabaseMutexTest
{
    protected function configureConnection(): void
    {
        $url = getenv('MUTEX_TEST_PGSQL_URL') ?: self::markTestSkipped('MUTEX_TEST_PGSQL_URL is not set.');

        config(['database.default' => 'pgsql', 'database.connections.pgsql.url' => $url]);
    }
}
