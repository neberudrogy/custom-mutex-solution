<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Mutex\Lock;
use App\Mutex\Mutex;
use App\Mutex\MutexUnavailable;

final class InMemoryMutex implements Mutex
{
    /** @var array<string, int> */
    public array $held = [];

    public bool $isDown = false;

    public function tryAcquire(string $key, int $ttlSeconds): ?Lock
    {
        $this->failIfDown();

        if (isset($this->held[$key])) {
            return null;
        }

        $this->held[$key] = $ttlSeconds;

        return new Lock($key, 'me');
    }

    public function release(Lock $lock): void
    {
        $this->failIfDown();
        unset($this->held[$lock->key]);
    }

    private function failIfDown(): void
    {
        if ($this->isDown) {
            throw new MutexUnavailable('down');
        }
    }
}
