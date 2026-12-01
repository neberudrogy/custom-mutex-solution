<?php

declare(strict_types=1);

use App\Infrastructure\Crunz\CrunzSchedulerEngine;
use App\Scheduler\TaskRegistry;
use Crunz\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

/** @var Application $app */
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$schedule = new Schedule;
(new CrunzSchedulerEngine($schedule, $app->basePath('artisan')))->register($app->make(TaskRegistry::class));

return $schedule;
