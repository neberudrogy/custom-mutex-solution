<?php

declare(strict_types=1);

namespace App\Scheduler;

enum RunStatus
{
    case Succeeded;
    case Failed;
    case TimedOut;
    case SkippedOverlap;
    case SkippedSlotTaken;
    case MutexUnavailable;
}
