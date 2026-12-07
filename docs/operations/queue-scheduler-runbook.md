# Queue, Scheduler and Worker Operations Runbook

## Scope and current defaults

This runbook covers Laravel queue workers and scheduled commands used by payroll, cheque reminders, financial due reminders and the shared data-exchange/integration modules.

The application currently defaults to the `database` queue driver, enables `QUEUE_AFTER_COMMIT=true`, and stores failed jobs using `database-uuids`. The database, Beanstalkd and Redis connection defaults set `retry_after` to **3900 seconds**. The longest declared job timeout currently found in the repository is **3600 seconds** on data import/export jobs. Keep the reservation expiry strictly greater than the longest job timeout, with at least the current 300-second margin.

Environment variables override these defaults. In particular, verify that `DB_QUEUE_RETRY_AFTER`, `BEANSTALKD_QUEUE_RETRY_AFTER` or `REDIS_QUEUE_RETRY_AFTER` is not set to an older value such as 90. The example environment file now declares `DB_QUEUE_RETRY_AFTER=3900`.

## Production worker

Run a persistent worker under a process supervisor. For the default database connection:

```sh
php artisan queue:work database --sleep=3 --tries=3 --timeout=3600
```

The worker must be restarted after each deployment so it loads the new code:

```sh
php artisan queue:restart
```

For Supervisor-based deployments, use an absolute path to the release's PHP executable and Artisan file, enable automatic start/restart, redirect stderr to the worker log, and set `stopwaitsecs` to at least 3700 seconds so a long-running import/export job can finish during a graceful stop. Do not configure a process manager timeout shorter than the job's declared timeout.

Use the same queue connection, queue name and shared database/cache configuration for all workers serving one environment. Do not point a worker at a different Tenant database or at a production queue from a staging environment.

### Reservation / visibility timeout requirements

- Database queue: `DB_QUEUE_RETRY_AFTER >= 3900`.
- Beanstalkd queue: `BEANSTALKD_QUEUE_RETRY_AFTER >= 3900` and Beanstalkd TTR must be aligned with that reservation window.
- Redis queue: `REDIS_QUEUE_RETRY_AFTER >= 3900`.
- SQS: configure the queue's visibility timeout in AWS to at least 3900 seconds; it is a queue-side setting and is not supplied by the application's SQS connection block.
- Keep `QUEUE_AFTER_COMMIT=true`; dispatches inside a database transaction must not become visible before that transaction commits.

A value below the job timeout can make a still-running job visible to another worker, causing concurrent duplicate processing. A value far above the timeout delays recovery after a worker crash; retain the repository's 3900-second balance unless the longest job timeout changes.

## Scheduler

Run the Laravel scheduler once per minute. Linux cron entry (replace the paths with the actual deployment paths):

```cron
* * * * * cd /srv/lenya/current && /usr/bin/php artisan schedule:run >> /srv/lenya/shared/storage/logs/scheduler.log 2>&1
```

On Windows/WAMP, create a Task Scheduler task that runs `php.exe artisan schedule:run` with the project directory as **Start in**, repeating every one minute. Use the PHP executable belonging to the intended WAMP PHP version. The scheduled task is not a substitute for the persistent queue worker.

The repository scheduler currently declares the following tasks in `routes/console.php`:

| Schedule | Command |
|---|---|
| Every 5 minutes | `payments:vandar-reconcile` |
| Every 15 minutes | `financial:send-due-reminders` |
| Every 15 minutes | `data-exchange:recover-stuck-exports` |
| Every 15 minutes | `integrations:recover-stuck-deliveries` |
| Every 30 minutes | `cheques:deliver-reminders` |
| Hourly | `subscriptions:expire` |
| Daily at 01:15 | `payroll:finalize-contract-terminations` |
| Daily at 02:15 | `loyalty:expire-points` |
| Daily at 03:30 | `data-exchange:prune-expired-exports` |
| Daily at 04:15 | `sms:prune-delivery-reports` |
| Daily at 04:45 | `api:prune-expired-idempotency-keys` |
| Daily at 05:15 | `data-exchange:prune-expired-imports --days=90` |

Every scheduled task also uses its configured `withoutOverlapping` expiry. Verify the live schedule with `php artisan schedule:list` after deployment rather than assuming this source snapshot proves a host scheduler is running.

Some commands interpret dates in each Workspace's configured timezone; do not replace those calculations with the server's timezone.

The `withoutOverlapping` locks depend on a shared cache store. For multiple application nodes, all scheduler nodes must share the same cache backend and prefix. Avoid independently running separate schedulers with isolated cache stores.

## Unique delivery jobs and shared cache locks

The outbound SMS, webhook delivery and SMS delivery-report jobs implement Laravel's unique-job contract. Their uniqueness keys are scoped to the persisted message, delivery or provider-message record, so repeated recovery dispatches do not create concurrent active jobs for the same record. Current lock lifetimes are 4500 seconds for SMS and delivery reports, and 7200 seconds for webhooks. These lifetimes exceed the configured queue reservation window and the longest declared worker timeout.

This is an additional queue-level guard, not a replacement for the services' database row locks, delivery-state checks, persisted attempts or provider idempotency. Keep those protections in place when changing retry or recovery behavior.

Unique-job locks and scheduler `withoutOverlapping` locks use the configured cache store. Every dispatcher, scheduler and worker participating in the same environment must share a cache backend and prefix that supports atomic locks. A local `array` cache is suitable only for single-process tests, not for multiple production nodes. Do not run multi-node workers with isolated per-node cache stores.

### Durable failover warning

The current `failover` queue connection lists `database` followed by Laravel's `deferred` driver. Deferred execution is not a durable secondary queue: it does not persist work as a separately recoverable queue record. Keep the application default on the persistent `database` queue for financially consequential workflows. Do not switch payroll, payable, reconciliation or integration delivery to the `failover` connection under the assumption that its deferred fallback provides durable failover. A different persistent fallback must be configured and rehearsed before use.

## Operations and failure recovery

Useful inspection commands:

```sh
php artisan schedule:list
php artisan queue:failed
php artisan about
```

After investigating a failed job and confirming the underlying issue is corrected, retry only the relevant job:

```sh
php artisan queue:retry <failed-job-uuid>
```

Forget a failed-job record only after its payload and operational evidence are no longer needed:

```sh
php artisan queue:forget <failed-job-uuid>
```

Do not routinely run `queue:flush`, `queue:clear`, or delete queue tables. These operations can discard work and audit evidence.

Scheduled recovery commands requeue stale data exports and SMS, webhook or import work. Review each record's current status and idempotency key before any manual dispatch. The SMS and webhook services apply bounded retries and persist delivery attempts; external retries must not bypass those services.

The recovery commands also cover **orphaned queued work** whose initial after-commit dispatch was lost: SMS messages are eligible after 15 minutes without a worker, and data exports after one hour. Webhook deliveries already use the same 15-minute stale-queued recovery window. A recovery claim is protected by a row lock and status/attempt checks; data exports refresh their queued timestamp so a failed queue dispatch is retried later without emitting a new job on every scheduler tick. Recently queued work is left alone.

SMS recovery deliberately uses different age thresholds by state. Orphaned `queued` messages and stale `sending` claims are considered after 15 minutes. A `retrying` message is not taken away from Laravel's configured backoff; the recovery command waits 80 minutes from its last update, exceeding the longest 1,200-second backoff and the 4,500-second unique-job lock. The queued-message recovery path does not mutate the message timestamp; `ShouldBeUnique` prevents overlapping active jobs while a shared atomic cache lock is held. This prevents the scheduler from bypassing the provider retry schedule or repeatedly postponing recovery.

If a scheduler overlap lock appears stale, first prove that no matching command is still running. Only then consider `php artisan schedule:clear-cache`. Do not clear scheduler locks while a live command may still be executing.

## Deployment checklist

1. Deploy code and dependencies, then run the reviewed migrations.
2. Confirm `QUEUE_AFTER_COMMIT=true` and a reservation timeout greater than every job timeout.
3. Restart queue workers and ensure the supervisor reports them healthy.
4. Confirm the one-minute scheduler is active and `schedule:list` contains the expected tasks.
5. Check worker logs, `failed_jobs`, and the recovery-command output.
6. Verify that database queue rows, failed-job rows and cache locks use the same environment as the application.

## Evidence and outstanding gates

- Repository configuration declares database queue as the default and failed-job storage as `database-uuids`.
- Import/export jobs declare a 3600-second timeout; the reservation timeout has been increased to 3900 seconds.
- The scheduler and recovery commands exist in source. This document does **not** claim that a production supervisor, Windows scheduled task, monitoring alert or external queue broker has been configured.
- The runbook has not yet been rehearsed in the owner's WAMP environment. Final operational validation remains part of the end-of-workstream validation stage.
