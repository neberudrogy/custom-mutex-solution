<?php

declare(strict_types=1);

namespace App\Mutex;

final readonly class Lock
{
    public function __construct(public string $key, public string $owner) {}
}
