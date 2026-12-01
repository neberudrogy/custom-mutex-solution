<?php

declare(strict_types=1);

namespace Tests;

use App\Infrastructure\Laravel\DatabaseMutex;
use App\Mutex\Lock;
use App\Mutex\MutexUnavailable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;

class DatabaseMutexTest extends TestCase
{
    protected DatabaseMutex $mutex;

    private int $insertsToFail = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureConnection();
        Artisan::call('migrate:fresh');
        $this->mutex = new DatabaseMutex(DB::connection());
    }

    protected function configureConnection(): void {}

    public function test_second_owner_gets_null(): void
    {
        $this->acquireLock();

        self::assertNull($this->mutex->tryAcquire('k', 60));
    }

    public function test_keys_are_independent(): void
    {
        $this->acquireLock();

        self::assertNotNull($this->mutex->tryAcquire('other', 60));
    }

    public function test_released_lock_can_be_acquired_again(): void
    {
        $this->mutex->release($this->acquireLock());

        $this->acquireLock();
        self::assertNull($this->mutex->tryAcquire('k', 60));
    }

    public function test_expired_lock_can_be_taken_over(): void
    {
        $this->acquireLock();
        $this->expireLock('k');

        $this->acquireLock();
        self::assertNull($this->mutex->tryAcquire('k', 60));
    }

    public function test_late_owner_cannot_release_the_lock_of_its_successor(): void
    {
        $late = $this->acquireLock();
        $this->expireLock('k');
        $this->acquireLock();

        $this->mutex->release($late);

        self::assertNull($this->mutex->tryAcquire('k', 60));
    }

    public function test_lock_expires_after_its_ttl_by_the_clock_of_the_database(): void
    {
        $this->mutex->tryAcquire('k', 120);

        self::assertEqualsWithDelta(time() + 120, DB::table('mutex_locks')->value('expires_at'), 5);
    }

    public function test_owner_is_readable_for_diagnostics(): void
    {
        self::assertStringStartsWith(php_uname('n').':'.getmypid().':', $this->acquireLock()->owner);
    }

    public function test_acquiring_a_lock_leaves_other_expired_locks_alone(): void
    {
        $this->mutex->tryAcquire('old', 60);
        $this->expireLock('old');

        $this->mutex->tryAcquire('new', 60);

        self::assertSame(['new', 'old'], DB::table('mutex_locks')->orderBy('lock_key')->pluck('lock_key')->all());
    }

    public function test_only_expired_locks_are_deleted(): void
    {
        $this->mutex->tryAcquire('old', 60);
        $this->expireLock('old');
        $this->mutex->tryAcquire('live', 60);

        self::assertSame(1, $this->mutex->deleteExpiredLocks());
        self::assertSame(['live'], DB::table('mutex_locks')->pluck('lock_key')->all());
    }

    public function test_it_refuses_to_work_inside_a_transaction(): void
    {
        DB::beginTransaction();

        try {
            $this->expectException(LogicException::class);
            $this->mutex->tryAcquire('k', 60);
        } finally {
            DB::rollBack();
        }
    }

    #[TestWith(['acquire'])]
    #[TestWith(['release'])]
    public function test_database_errors_become_mutex_unavailable(string $operation): void
    {
        $lock = $this->acquireLock();
        DB::connection()->getSchemaBuilder()->drop('mutex_locks');

        try {
            if ($operation === 'acquire') {
                $this->mutex->tryAcquire('k', 60);
            } else {
                $this->mutex->release($lock);
            }
            self::fail('MutexUnavailable was not thrown.');
        } catch (MutexUnavailable $e) {
            self::assertInstanceOf(PDOException::class, $e->getPrevious());
        }
    }

    public function test_a_deadlock_is_retried_because_the_database_is_available(): void
    {
        $this->failNextInserts(2);
        $this->acquireLock();

        $this->failNextInserts(3);
        $this->expectException(MutexUnavailable::class);
        $this->mutex->tryAcquire('other', 60);
    }

    private function acquireLock(): Lock
    {
        $lock = $this->mutex->tryAcquire('k', 60);
        self::assertNotNull($lock);

        return $lock;
    }

    private function expireLock(string $key): void
    {
        DB::table('mutex_locks')->where('lock_key', $key)->update(['expires_at' => 1]);
    }

    private function failNextInserts(int $count): void
    {
        $this->insertsToFail = $count;
        DB::connection()->beforeExecuting($this->failInsert(...));
    }

    private function failInsert(string $sql): void
    {
        if (str_starts_with($sql, 'insert') && $this->insertsToFail > 0) {
            $this->insertsToFail--;

            throw new PDOException('deadlock detected');
        }
    }
}
