<?php

declare(strict_types=1);

use App\Mutex\Mutex;
use App\Mutex\MutexUnavailable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mutex = $app->make(Mutex::class);

/** @var array{string, string, string} $argv */
[, $counterFile, $increments] = $argv;

for ($done = 0; $done < (int) $increments;) {
    try {
        $lock = $mutex->tryAcquire('counter', 30);
    } catch (MutexUnavailable) {
        continue;
    }

    if ($lock === null) {
        usleep(random_int(200, 2_000));

        continue;
    }

    $value = (int) file_get_contents($counterFile);
    usleep(random_int(0, 1_000));
    file_put_contents($counterFile, (string) ($value + 1));
    $done++;

    for ($released = false; ! $released;) {
        try {
            $mutex->release($lock);
            $released = true;
        } catch (MutexUnavailable) {
        }
    }
}
