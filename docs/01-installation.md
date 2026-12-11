# Installation

```bash
composer require refactor-circus/impex
php artisan vendor:publish --tag=impex-config
php artisan vendor:publish --tag=impex-migrations
php artisan migrate
```

Impex needs PHP 8.5 and Laravel `^13.46`. Install the `pcntl` extension on
your queue workers: it is what lets a worker time a job out, and since 13.34
Laravel tells the job first, so a batch item about to be killed gives itself up
for an immediate retry. See [Scale](06-scale.md#batch-items-whose-worker-dies).

## The scheduled sweep is not optional

```php
// routes/console.php, or bootstrap/app.php
Schedule::command('impex:tick')->everyMinute();
```

The package registers this itself when `impex.timers.enabled` is not `false`, so
you only need to add it manually if you have disabled that. It registers it in
the foreground with a five-minute overlap lock (`impex.timers.background`,
`impex.timers.overlap_minutes`). If you schedule it yourself, do the same: a
backgrounded tick on a serverless scheduler stalls once the invocation is
frozen, and `withoutOverlapping()`'s default 24-hour lock, left behind by a
killed tick, skips every sweep for a day.

**Without it, a run that sleeps or waits on a signal for longer than the queue's
delay ceiling never wakes.** `impex:tick` is also the repair pass: it reclaims
steps and batch items whose invocation was killed mid-flight, finalises
batches whose completion check was throttled, queues subscription detection a
lost job never ran, and retries subscription deliveries once their backoff has
elapsed.

## Schedule pruning

`impex:prune` is not scheduled for you. Run it daily:

```php
Schedule::command('impex:prune')->daily();
```

It deletes, in dependency order, runs, ledger messages, subscription events,
delivery attempts and artifacts past their `impex.retention` windows. Without
it the ledger and the event sequence grow forever.

## Publish tags

| Tag | Contents |
|---|---|
| `impex-config` | `config/impex.php` |
| `impex-migrations` | the migrations |
| `impex` | both of the above |

Impex ships no views, translations or assets: it has no UI of its own. For a
dashboard, install Atrium 2.1 and set up its Impex integration on Atrium's side;
it calls Impex's JSON API. See [Dashboard](11-dashboard.md).

## Exposing the API

The JSON API is on by default (`impex.routes.enabled`) under `impex/`, and
it signs in with Passport by default (`impex.routes.middleware` is
`['api', 'auth:api']`), because it triggers and cancels workflows and reads
every payload that has crossed the boundary. `laravel/passport` comes with
Impex; install it once in the host:

```bash
php artisan passport:install
```

```php
// config/auth.php
'guards' => [
    'api' => ['driver' => 'passport', 'provider' => 'users'],
],
```

and add `Laravel\Passport\HasApiTokens` to your user model. Atrium 2.1's page
runs Passport's `CreateFreshApiToken`, so the Impex module signs in with
Passport's `laravel_token` cookie; other clients send a Passport access token.
To keep another guard, replace `auth:api`:

```php
// config/impex.php
'routes' => [
    'middleware' => ['api', 'auth:sanctum'],
],
```

The API is described by `openapi.json` at the package root, and a typed
TypeScript client, `@refactor-circus/impex-client`, lives in its `client/`
folder. See [HTTP API](09-api.md#openapi-and-the-typescript-client).

## Mail

Impex records only the mail it sends itself, through a `mail` channel: a JSON
payload that the channel's mail handler builds the mail from. The
application's other mail (Mailables, notifications, password resets) is not
recorded. See [Channels and transports](18-channels.md#mail-handlers).

## The subscriber API

Subscribers manage their own subscriptions on a stack that verifies their
Passport token with `CheckToken` by default. To use other OAuth middleware,
replace it, never with `['api']` alone:

```php
// config/impex.php
'routes' => [
    'subscriber_middleware' => ['api', 'auth:api'],   // user tokens only
],
```

Each subscriber is then found by its token's OAuth client, matched to a
subscriber's `client_id`. See [Subscriptions](19-subscriptions.md#the-subscriber-api).

## Vapor checklist

Impex is built for a runtime with a hard execution ceiling, a small queue
message, no local disk and no shared memory. Five settings make that work:

```php
// config/impex.php
'artifacts' => [
    'disk' => 's3',            // Lambda has no persistent local filesystem
],

'cache' => [
    'store' => 'dynamodb',     // locks must be shared across invocations
],

'limits' => [
    'max_step_seconds' => 840, // below Lambda's 900s ceiling
    'lease_seconds' => 900,    // must exceed max_step_seconds
],

'queue' => [
    'connection' => 'sqs',
],
```

`lease_seconds` **must** stay above `max_step_seconds`. If it does not, a
legitimately slow step has its lease reclaimed while it is still working, and
runs twice.

### Why each one

| Constraint | What the package does | What you must set |
|---|---|---|
| 900s execution ceiling | one step per invocation; long steps checkpoint and resume | `limits.max_step_seconds` |
| 256KB SQS message limit | jobs carry ULIDs only; payloads above the threshold go to a disk | `artifacts.disk` |
| 15-minute SQS delay cap | long waits become timer rows swept by `impex:tick` | the schedule entry |
| at-least-once delivery | steps and batch items are leased before they execute | `limits.lease_seconds` |
| no shared memory | drives are serialised with a cache lock | `cache.store` |

A cache store that cannot take atomic locks raises an exception naming the store
rather than silently allowing two invocations to replay the same run.

## Verifying the install

```bash
php artisan impex:run --help
php artisan impex:tick
```

A first flow, end to end:

```php
// app/Flows/PingFlow.php
final class PingFlow extends \RefactorCircus\Impex\Domains\Flow\Support\Flow
{
    public function handle(string $message): array
    {
        return $this->action(\App\Flows\Actions\Echo::class, $message)->run();
    }
}

// app/Flows/Actions/Echo.php
final class Echo
{
    public function execute(string $message): array
    {
        return ['echoed' => $message];
    }
}

// config/impex.php
'flows' => ['ping' => \App\Flows\PingFlow::class],
```

```bash
php artisan impex:run ping --argument="hello"
php artisan queue:work --once
```
