<?php

declare(strict_types=1);

namespace App\Infrastructure\Laravel;

use App\Mutex\Lock;
use App\Mutex\Mutex;
use App\Mutex\MutexUnavailable;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\Query\Builder;
use LogicException;
use PDOException;
use Throwable;

final readonly class DatabaseMutex implements Mutex
{
    use DetectsConcurrencyErrors;

    public function __construct(private Connection $connection) {}

    public function tryAcquire(string $key, int $ttlSeconds): ?Lock
    {
        $owner = php_uname('n').':'.getmypid().':'.bin2hex(random_bytes(8));

        $acquired = $this->retryOnDeadlock(function () use ($key, $owner, $ttlSeconds): bool {
            $now = $this->databaseTimestamp();
            $this->locksTable()->where('lock_key', $key)->where('expires_at', '<', $now)->delete();

            return $this->locksTable()->insertOrIgnore(['lock_key' => $key, 'owner' => $owner, 'expires_at' => $now + $ttlSeconds]) === 1;
        });

        return $acquired ? new Lock($key, $owner) : null;
    }

    public function release(Lock $lock): void
    {
        $this->retryOnDeadlock(fn (): int => $this->locksTable()->where('lock_key', $lock->key)->where('owner', $lock->owner)->delete());
    }

    public function deleteExpiredLocks(): int
    {
        return $this->retryOnDeadlock(fn (): int => $this->locksTable()->where('expires_at', '<', $this->databaseTimestamp())->delete());
    }

    private function databaseTimestamp(): int
    {
        $now = $this->connection->scalar(
            $this->connection->getDriverName() === 'sqlite' ? 'SELECT unixepoch()' : 'SELECT CAST(floor(extract(epoch FROM clock_timestamp())) AS bigint)',
            useReadPdo: false,
        );

        return is_numeric($now) ? (int) $now : throw new MutexUnavailable('The database did not return its time.');
    }

    private function locksTable(): Builder
    {
        return $this->connection->table('mutex_locks');
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $query
     * @return T
     */
    private function retryOnDeadlock(Closure $query): mixed
    {
        if ($this->connection->transactionLevel() > 0) {
            throw new LogicException('A lock taken inside a transaction is invisible to others and lost on rollback.');
        }

        try {
            return retry(3, $query, when: fn (Throwable $e): bool => $this->causedByConcurrencyError($e));
        } catch (PDOException $e) {
            throw new MutexUnavailable($e->getMessage(), previous: $e);
        }
    }
}
