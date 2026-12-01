# custom-mutex-solution

Cron scheduler with its own distributed mutex. Laravel 13, PHP 8.6, Postgres. Runs on Laravel Scheduler or crunz.

## Requirements

| Requirement | How it is solved |
|---|---|
| Interfaces for **Scheduler** and **Mutex**, so that Laravel can be swapped at any time (specifically for crunz) | `SchedulerEngine` and `Mutex`, adapters in `app/Infrastructure`, boundaries checked by deptrac |
| **Working implementation on top of the Laravel Scheduler** | `LaravelSchedulerEngine` and `scheduler:run-task` |
| **Own mutex**, because the mutex of the Laravel scheduler is unreliable | `DatabaseMutex`: owner, time from the database, the primary key decides who gets the lock |
| **Run commands/jobs at a given time** by crontab notation | `ScheduledTask` (cron, time zone) and `TaskRunner` |

## Run

```bash
docker compose up -d --build
docker compose logs -f scheduler-a scheduler-b
docker compose --profile crunz up -d
docker compose run --rm --build check
```

- `demo.quick` runs `artisan inspire` every minute, on one server only.
- `demo.slow` sleeps 150 s every 2 minutes, so every other run is skipped as overlapping.

Crontab of each server, after `php artisan migrate`:

```
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
* * * * * cd /path/to/project && vendor/bin/crunz schedule:run >> /dev/null 2>&1
```

Use one of the two lines. Tasks are in `app/Tasks`.

## Tests

`docker compose run --rm --build check` runs PHPUnit, PHPStan level 10 and deptrac.

| Area | Scenarios |
|---|---|
| Mutex (SQLite and Postgres) | second owner gets nothing, released or expired lock can be taken over, late owner cannot release the lock of its successor, TTL by the database clock, daily cleanup of expired locks, refused inside a transaction, database error, retried deadlock |
| Mutual exclusion (SQLite and Postgres) | 6 processes increment one counter, none is lost |
| Task runner | success, failure, timeout, slot runs once, overlap skipped or allowed, every server, `--force`, locks unavailable, failed release, process that cannot start |
| `scheduler:run-task` | exit code, one run per slot, unknown task, SIGTERM and SIGINT passed on to the task |
| Scheduled task | invalid id, cron, timeout and time zone, slot of a late server, hour repeated by the clock change |
| Engines | Laravel and crunz only start `scheduler:run-task`, time zone of the task |
| Process runner | exit code, working directory, kill after timeout, kill by signal, missing program |

Live run of two Laravel servers (a, b) and one crunz server (c):

| Time | `demo.quick` | `demo.slow` |
|---|---|---|
| 20:07 | b succeeded, a and c skipped (slot taken) | |
| 20:08 | a succeeded, b and c skipped (slot taken) | a started, b and c skipped (slot taken) |
| 20:09 | a succeeded, b and c skipped (slot taken) | still running |
| 20:10 | a succeeded, b and c skipped (slot taken) | a skipped (overlap), b and c skipped (slot taken) |

## How it works

The engine only starts `php artisan scheduler:run-task <id>`:

1. Slot lock: did this run already start on another server? Expires after 1 hour.
2. Overlap lock: is the previous run still in progress? Expires after the task timeout + 60 s.
3. The task runs as a child process and is killed on timeout.
4. The overlap lock is released and the result logged.

Exit codes: `0` succeeded or skipped, `124` timed out, `69` locks unavailable, otherwise the code of the task.

## Decisions

- Own mutex: Laravel's [releases locks without checking the owner](https://github.com/laravel/framework/blob/v13.44.1/src/Illuminate/Console/Scheduling/CacheEventMutex.php#L85) and expires after 24 h by default.
- Locks are in the database, its clock decides when they expire. Expired ones are deleted daily by the task `locks.delete-expired`.
- If locks are unavailable, the task does not run.
- `everyServer` turns off the slot lock, `allowOverlap` the overlap lock.

## Limits

- Crashed and missed runs are not repeated.
- A timeout kills only the direct child.
- No fencing, sub-minute tasks, closures or Windows.

## Assumptions

- The Laravel version was not specified (apart from the docs link), so the latest major is used. The known race of its mutex ([#50330](https://github.com/laravel/framework/issues/50330)) is fixed there since 13.37, but releasing a lock without checking the owner is not. The solution is the same for Laravel 12.
- Several servers share one database, each has its own cron.
- A job is a command run as a process; a queue job needs an artisan command.
- By default a task runs on one server and never overlaps itself.
- A missed run is better than two at once, so nothing runs without locks.

## Questions

- How many servers, and which database and Laravel version do you use?
- Does "job" mean a queue job?
- How long is the longest task, and are tasks idempotent?
