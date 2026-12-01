<?php

declare(strict_types=1);

namespace App\Mutex;

interface Mutex
{
    /** @throws MutexUnavailable */
    public function tryAcquire(string $key, int $ttlSeconds): ?Lock;

    /** @throws MutexUnavailable */
    public function release(Lock $lock): void;
}
