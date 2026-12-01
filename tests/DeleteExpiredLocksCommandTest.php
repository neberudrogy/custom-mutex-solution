<?php

declare(strict_types=1);

namespace Tests;

use App\Mutex\Mutex;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

final class DeleteExpiredLocksCommandTest extends TestCase
{
    public function test_expired_locks_are_deleted_and_counted(): void
    {
        Artisan::call('migrate');
        $mutex = $this->app->make(Mutex::class);
        $mutex->tryAcquire('old', 60);
        $mutex->tryAcquire('live', 60);
        DB::table('mutex_locks')->where('lock_key', 'old')->update(['expires_at' => 1]);

        self::assertSame(0, Artisan::call('scheduler:delete-expired-locks'));
        self::assertSame('Deleted expired locks: 1', trim(Artisan::output()));
        self::assertSame(['live'], DB::table('mutex_locks')->pluck('lock_key')->all());
    }
}
