<?php

declare(strict_types=1);

namespace App\Scheduler;

use Cron\CronExpression;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class ScheduledTask
{
    /** @param non-empty-list<string> $command */
    public function __construct(
        public string $id,
        public string $cron,
        public array $command,
        public string $timezone = 'UTC',
        public int $timeoutSeconds = 3_600,
        public bool $allowOverlap = false,
        public bool $everyServer = false,
        public string $description = '',
    ) {
        if (preg_match('/\A[a-z0-9][a-z0-9._-]{0,63}\z/', $id) !== 1) {
            throw new InvalidArgumentException("Invalid task id \"{$id}\".");
        }

        if ($timeoutSeconds < 1) {
            throw new InvalidArgumentException("Task \"{$id}\" needs a positive timeout.");
        }

        new CronExpression($cron);
        new DateTimeZone($timezone);
    }

    public function slotLockKey(DateTimeImmutable $now): string
    {
        $slot = DateTimeImmutable::createFromInterface(
            (new CronExpression($this->cron))->getPreviousRunDate($now, 0, true, $this->timezone),
        );

        return "slot:{$this->id}:".$slot->setTimezone(new DateTimeZone('UTC'))->format('YmdHi');
    }

    public function overlapLockKey(string $server): string
    {
        return "task:{$this->id}".($this->everyServer ? ":{$server}" : '');
    }
}
