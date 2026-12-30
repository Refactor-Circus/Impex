---
name: impex-development
description: >
  Build and operate workflows with the refactor-circus/impex package in Laravel
  applications: writing flows and actions, making them safe to replay, keeping
  them inside serverless execution limits, and triggering them from the API,
  console, or scheduler.
license: MIT
metadata:
  author: Jay Fletcher
---

# Impex

Use this skill when a Laravel application runs multi-step work with `refactor-circus/impex`
— writing a flow, adding an action, making long or large work survive a
serverless timeout, or tracking data crossing the application boundary.

## Primary Goal

- express the work as a deterministic flow whose every step is recorded, so a
  run survives worker restarts and at-least-once queue delivery without
  repeating side effects

## Workflow

### 1. Confirm the package is wired

- `refactor-circus/impex` is in `composer.json`
- migrations are published: `php artisan vendor:publish --tag=impex-migrations`
- **`impex:tick` is on the schedule.** Without it, any run that sleeps or waits
  on a signal past the queue's delay ceiling never wakes. This is not optional.
  It also reclaims dead workers' step and batch item leases and retries
  subscription deliveries. Schedule `impex:prune` daily yourself.
- `impex.cache.store` points at a store that supports atomic locks and is shared
  across workers — Redis or DynamoDB on Vapor, never `array` or a per-instance
  store, because Lambda shares no memory between invocations

### 2. Write the flow

A flow is a class extending `RefactorCircus\Impex\Domains\Flow\Support\Flow` with a public `handle()`.
Register it in `config/impex.php` under `flows`, keyed by slug.

```php
final class ExtractProductsFlow extends Flow
{
    public function handle(string $query, int $limit = 50): array
    {
        $hits = $this->action(SearchProducts::class, $query, $limit)->run();

        [$pricing, $inventory] = $this->parallel()
            ->action(FetchPricing::class, $hits)
            ->action(FetchInventory::class, $hits)
            ->run();

        $this->action(WriteToPim::class, $hits, $pricing, $inventory)
            ->undoWith(RollbackPimWrite::class, $hits)
            ->run();

        return ['products' => count($hits)];
    }
}
```

`handle()` is **re-executed from the top on every resume**. Each DSL call is
keyed by its position in the replay, so the method must be deterministic: same
inputs, same sequence of calls, every time.

### 3. Write the actions

An action is any container-resolvable class with a public `execute()`. It has no
base class to extend and no interface to implement.

```php
final class FetchPricing
{
    public function __construct(private readonly PricingClient $client) {}

    /**
     * @param  array<int, array{sku: string}>  $hits
     * @return array<string, float>
     */
    public function execute(array $hits): array
    {
        return $this->client->quote(array_column($hits, 'sku'));
    }
}
```

Arguments and return values must be JSON-serializable — plain arrays and
scalars. Anything above `impex.artifacts.inline_threshold` is written to the
artifact disk automatically; you do not need to handle that.

### 4. Make it safe to replay

Anything that cannot be recomputed identically must be wrapped:

```php
$stamp = $this->sideEffect('started-at', fn () => now()->toIso8601String());
$batch = $this->sideEffect('batch-id', fn () => (string) Str::ulid());
```

Read `references/determinism.md` before writing a flow that branches on
anything other than a recorded step result.

### 5. Keep it inside the execution limits

Two different ceilings, two different tools:

- **A single action that may run long** — extend `ResumableAction`, check
  `shouldYield()` at a checkpoint, and `return $this->yieldTo($cursor)`. The
  engine stores the cursor, releases the lease, and re-dispatches the same step.
- **Work spread over many items** — `fanOut()` up to `impex.limits.fan_out_max`
  (default 100), `batch()` above it. Replay is O(history) per drive, so
  per-item steps do not scale.
- **A different workflow entirely** — `child()`. The child is a run in its own
  right with its own rollback, and the parent parks on it.
- **Work that may hang rather than fail** — a deadline. `expiresAt()` on a step,
  `expiresAt:` on a run, or defaults in `impex.deadlines`. Enforced by
  `impex:tick`, because a step inside an upstream call cannot check a clock.

Read `references/serverless.md` before writing anything whose size is not known
in advance.

### 6. Record what crosses the boundary

Inbound traffic becomes a channel in `impex.channels`; outbound goes through
an outbound channel with `Impex::send($channel, $message)` (or, for ad hoc
calls, `Impex::http($channel, $runId, $stepId)`) so every call lands in the
ledger with the run and step that made it. Name only the headers worth storing —
`store_headers` exists because webhook headers routinely carry credentials.

A failed crossing can be replayed, unchanged or with an edited body
(`POST impex/messages/{message}/replay`, `replay-message-tool`, or
`app(ReplayMessageAction::class)->execute($message, new ReplayMessageData(body: $edited), $user)`):
inbound through its channel's flow, outbound queued through its channel, each in
a new run. The original never changes; the replay is a new message
whose `replayed_from_id` names it. Only a JSON body can be edited, and the
edit must be valid JSON; a body that is not JSON cannot be replayed at all. Only a kept body
can be replayed, so a
channel whose failures you may want to replay keeps them (`body_policy`
`all` or `failures`).

### 7. Trigger it

```php
Impex::run('extract-products', ['drill bits', 50], idempotencyKey: $requestId);
```

```
php artisan impex:run extract-products --argument="drill bits" --argument=50
```

Or put a cron expression in `impex.schedule` keyed by slug. A row in
`impex_flows` overrides that schedule and can disable the flow without a deploy.

Over HTTP, `POST impex/flows/{flow}/runs` answers `202` with the run. Over MCP,
`run-flow-tool` does the same — both call one Action. The API signs in with
Passport by default: `impex.routes.middleware` is `['api', 'auth:api']`
(`laravel/passport` comes with Impex; run `php artisan passport:install`, put the
`api` guard on the `passport` driver in `config/auth.php` and `HasApiTokens` on
the user model; replace `auth:api` to keep another guard). The JSON API
(`impex.routes.enabled`) and the web MCP server at `/mcp/impex`
(`impex.mcp.web.enabled`) are on by default, and `impex.mcp.web.middleware` is
`['api', 'auth:api']` too: keep an authentication middleware on both, since both
trigger and cancel workflows and read every recorded payload. The local MCP
server (`php artisan mcp:start impex`, `impex.mcp.local.enabled`) is on only
while `APP_ENV` is `local`. Tests sign in with `$this->actingAs($user, 'api')` or `Passport::actingAs($user)`. With
`impex.authorization.enabled` on (the default), both act as the signed-in user: they
list only the runs that user owns, attach them as `owner` of runs they start,
and check every call against the model policies in `impex.policies` (a run's
owners may do anything; steps, owners, signals and messages follow the run).
Everyone else needs an `impex.*` ability (`ImpexAbilities`, defined in
Keystone's `Abilities`: `impex.runs.view|start|signal|cancel|retry|share`,
`impex.batches.view`, `impex.messages.view|replay|replay-any`, `impex.artifacts.view`,
`impex.flows.view`, `impex.channels.view|create|update|delete`,
`impex.streams.view`, `impex.subscribers.view|create|update|delete`,
`impex.subscriptions.view|create|update|delete|export`, `impex.deliveries.view`,
`impex.settings.view`, `impex.audit.view`), which allows it on every record and
lists every record (`impex.messages.replay` only failed messages;
`impex.messages.replay-any`, which no role holds by default, any). Grant them through Guardian (`guardian:sync-permissions`)
or, without a role store, the Gate; in tests use Keystone's
`FakePermissions::install()->grant($user, 'impex.runs.view')`.
Replace a policy by pointing its model at your own class there. Inbound channel
endpoints are signature-authenticated, never user-authorized. With
`impex.authorization.enabled` off (`IMPEX_AUTHORIZATION_ENABLED=false`), every
signed-in caller passes Impex's ability checks and may do everything; the route
middleware still authenticates them. Tests that rely on it off set
`config()->set('impex.authorization.enabled', false)`. A v2.0 config whose
`authorization` is a plain boolean is still read.

Table names come from `impex.tables` (`'runs' => 'impex_runs'`, ...). Rename
them before migrating; in your own queries ask
`RefactorCircus\Impex\Support\Tables::name('runs')` or the model's
`getTable()` rather than writing `impex_runs`.

### 8. Test it

The package ships assertions: `RefactorCircus\Impex\Testing\Flows`. `Flows::run()` drives
a run to completion in-process with no worker; `Flows::travelTo()` moves the
clock and runs the sweep, which is how you test a timeout, a sleep, or a
deadline. Write `Flows::redeliverSteps()` for any flow touching a
non-idempotent upstream — that is the test that at-least-once delivery does not
repeat a side effect.

### 9. Watch it

Impex is a JSON API plus an MCP server; it ships no PHP UI, views or Blade,
and no Impex class may use Atrium (an arch test checks it). For a UI, install
Atrium 2.1 (the module is built for shared API `2.0`; Atrium 2.0 refuses it): it loads the Atrium front-end module Impex ships (built JavaScript
in `dist/atrium`, declared in `composer.json` under `extra.atrium`), which calls
the API through the generated `@refactor-circus/impex-client` package. Its
settings live under
`atrium.integrations.impex.*` on Atrium's side, never in `config/impex.php`.
`impex.routes.middleware` decides who may call the API (`auth:api` by default,
which Atrium 2.1's Passport `laravel_token` cookie satisfies), and with
`impex.authorization.enabled` on every call asks the policies and lists only the
caller's own runs, unless they hold `impex.runs.view`, which shows every run.

A dashboard reads three endpoints rather than computing figures itself:
`GET impex/stats` (runs per status, active runs, the five latest failures,
24-hour inbound and outbound message counts, `messages` `null` when the
caller may not list messages), `GET impex/search?q=&limit=` (runs by flow or
id prefix, newest first, `limit` 1–25, default 5) and
`GET impex/settings-summary` (retention, limits, artifacts and preview size,
a fixed list of keys). Stats and search ask `viewAny` on `RunModel`, the
settings summary `impex.settings.view`. They have no MCP
tools; agents use `list-runs-tool`.

The API is described by `openapi.json` at the package root (OpenAPI 3.1, each
`operationId` the route name), and `client/` holds the TypeScript client
generated from it. After changing a route, request, Data or resource, run
`composer client:generate` in the package and commit `openapi.json` and
`client/`; a Pest test fails while either is stale.

Over MCP the tools sit behind `search_tools` and
`execute_tools`; use `list-runs-tool` and `show-run-tool`. A run at `waiting` is
blocked on a signal or a timer, not stuck. A failed run may have rolled back —
check the steps with phase `rollback` to see what was rolled back. Structured
tool answers carry the record under `data` (lists add `meta.next_cursor`; pass
it back as `cursor`), and every tool declares its `outputSchema()`.
Keen serves Impex's history (refactor-circus/keen, which Impex requires and
always installs): while `impex.audit.enabled` is on, `GET impex/history`
(`impex.history.index`) and `list-impex-history-tool` show who changed what;
off, the route answers 404 and the tool is not offered. The whole history
needs `impex.audit.view`. The history tool is Keen's, not one of
`ImpexServer::TOOLS`. Cortex offers Impex to its agents on its own when
`refactor-circus/cortex` 3 is installed, with no setup; set
`impex.cortex.enabled` to false to keep Impex out of it. Cortex agents call
the tools as `impex__{tool}` (`impex__list-runs-tool`).

Impex's own Actions (channels, subscriptions, runs, signals, the ledger) take a
`final readonly` Data object, never an array — `new CreateSubscriberData(name:
'Acme')`, or `XData::from($input)` to validate untrusted input with the Data's
own `rules()`. Flows themselves (`Impex::run()`, the DSL) are unchanged.

## Rules, References, and Templates

Read before executing:

- `references/determinism.md` — the replay contract and what breaks it
- `references/serverless.md` — timeouts, payload limits, long waits, resume

The package's own `docs/` directory carries the full reference: the DSL
(`02-flows.md`), rollback (`04-rollback.md`), scale (`06-scale.md`),
the ledger (`07-ledger.md`), the API, `openapi.json` and the client
(`09-api.md`), MCP (`10-mcp.md`), the Atrium 2.1 UI (`11-dashboard.md`),
extending (`12-extending.md`), every config key (`13-configuration.md`),
every table (`14-schema.md`), channels and transports (`18-channels.md`), and
subscriptions (`19-subscriptions.md`).

## Queue middleware and batch items

Give Impex's jobs (`DriveRun`, `ExecuteStep`, `SeedBatch`, `ProcessBatchItem`,
`DetectStream`, `DeliverSubscription`, `ExportSubscription`, in
`RefactorCircus\Impex\Jobs`) queue middleware through config, never by subclassing them:

```php
'jobs' => [
    'middleware' => [
        '*' => [\App\Queue\TagWithTenant::class],                      // every job
        \RefactorCircus\Impex\Jobs\DeliverSubscription::class => [
            [\Illuminate\Queue\Middleware\RateLimited::class, 'impex-deliveries'], // [class, ...args]
            \App\Queue\SubscriptionLocks::class,                       // a JobMiddlewareFactory
        ],
    ],
],
```

A `RefactorCircus\Impex\Contracts\JobMiddlewareFactory` implements
`middleware(object $job): array` to build middleware from the job in hand.
Entries are class names or arrays only, so the config caches; they are read
when the job runs.

Batch items are leased while `ProcessBatchItem` runs. `impex:tick` reclaims an
item whose worker died once its lease lapses (`BatchRunner::reclaimLeases()`),
counting the attempt, so a poison item fails (`BatchItemAbandonedException`)
rather than blocking its batch. `ProcessBatchItem` implements Laravel's
`Interruptible` (Laravel `^13.34`, `pcntl`): on `SIGALRM` — the worker timing
it out — it abandons the item at once for an immediate retry; on `SIGTERM` it
lets the item finish. Size `tries()` on a batch knowing that a killed attempt
counts.

## Channels, transports and subscriptions

Impex is the application's one way in and out. Send everything outbound
through a channel so it is recorded:

```php
Impex::send('carrier-api', ['zip' => '90210']);                 // http
Impex::send('ops-mail', ['sku' => $sku]);                         // mail, built by the channel's handler
Impex::send('partner-sftp', new OutboundMessage(body: $json));    // file (.json)
```

`Impex::send()` records the message, queues a run and returns a `Receipt` with
`messageId` and `runId`: accepted, never delivered. There is no send-now call, so
never read an outcome from the receipt; it is on the message (`sent_at`,
`status_code`, `error`, `failed()`) once the run is done. Do not wrap a send in
your own retry loop: a failed one is retried by its channel
(`'retry' => ['tries' => 5, 'backoff' => [60, 300, 900, 3600]]`, default
`impex.outbound.retry`; a 400, 413, 415 or 422 is not retried). Sent from an
action, give the message an `idempotencyKey`, since the action itself may run
twice.

A channel in either direction starts its `flow`, or the one its `flow_handler`
(a `ChannelHandler`) picks from the message. To do work around an outbound send,
give the channel a flow that calls `$this->deliver()->run()`. A flow that sends with
its own action (an SDK, a Saloon client) calls
`Impex::report($messageId, TransportResult::sent(…))` from that action, or the
message looks unsent for good; sending to the
channel that started the flow is refused as a loop (`ChannelLoopException`).

A payload with personal data that may be deleted before it is sent, or that must
not be stored in the ledger, is sent as a reference (ids) with
`new OutboundMessage(body: …, builder: MyBuilder::class)`; the `MessageBuilder`
builds the payload at each attempt.

A custom transport implements `endpoint()` and `send(): TransportResult`
(`TransportResult::sent()` / `::failed()`), and never records: Impex does.

Every channel carries JSON only. Inbound, a content type other than JSON or
`application/x-ndjson` is a `415` and a body that does not parse a `422`;
outbound, a payload that is not valid JSON throws `NonJsonPayloadException`
and nothing is recorded. A large payload goes as
`new OutboundMessage(stream: $handle, headers: ['Content-Type' => 'application/x-ndjson'])`
(or a streamed JSON document): it is checked and stored when it is accepted, and
the first invalid byte refuses it with its offset. A mail channel names a
`MailHandler` in `options.handler` (`build(array $payload, ChannelConfig $channel): Mailable`),
which builds the mail from the payload; the ledger records the payload, so a
mail replays through the handler. Never send CSV, XML or a Mailable through
a channel.

Channels live in `impex.channels` or `impex_channels` (runtime, via the
`/impex/channels` API or MCP). Outbound HTTP through a channel with a secret is
signed (Standard Webhooks). Only mail sent through a mail channel is
recorded; the application's own mail is not. `Impex::http()` and
`Impex::record()` record traffic as it went over the wire, in any format: they
are not channel sends, so the JSON-only rule does not apply to them.

Impex has no dependency on any domain package; any app can use all of it. To
push an app's own data to subscribers, write a stream (extend `AbstractStream`;
`StreamKind::Append` for events such as orders), register it and report change.
A subscriber following several streams holds one subscription per stream:

```php
Impex::streams()->register(ProductStream::class);       // extends AbstractStream
Impex::streams()->touch('showroom.products', $identifiers);   // snapshot stream
Impex::streams()->publish('orders', $number, 'order.shipped', $payload); // append stream
```

A stream's `snapshots()` must load a whole chunk in a constant number of
queries; its `matcher()` must index subscription filters, never expand them.
Subscribers manage subscriptions on `/impex/subscriber/...` behind
`impex.routes.subscriber_middleware` (Passport's `CheckToken` by default;
never `['api']` alone). Subscribe from code
with the Actions and their Data:

```php
$subscriber = app(CreateSubscriberAction::class)->execute(new CreateSubscriberData(name: 'Acme'), owner: $vendor);
$created = app(CreateSubscriptionAction::class)->execute($subscriber, CreateSubscriptionData::from([
    'stream' => 'showroom.products',
    'endpoint' => ['url' => 'https://acme.example/hooks'],
]));
// $created['secret'] is the signing secret, returned this once.
```

Pausing a flow (its `impex_flows` row, `enabled = false`) stops every
trigger: `Impex::run()` throws `DisabledFlowException`, and an inbound channel
bound to it answers `503` with `Retry-After`. An outbound message is accepted and
held until the flow is resumed. The row's `queue` and
`queue_connection` route new runs, and its `defaults` fill `handle()` parameters
a caller left out, by name. Stored channels are managed over the
`/impex/channels` API or the MCP channel tools. Measure the subscription pipeline with
`vendor/bin/testbench impex:bench` in the package workbench.

## Examples

- a supplier webhook lands on an inbound channel, which records the payload as a
  message and starts a flow that enriches ~40 SKUs with `fanOut()` and writes
  them to the PIM with a registered rollback
- a nightly catalogue sweep uses `batch()` over a million-row cursor whose seeder
  extends `ResumableAction` and checkpoints every few thousand rows, finishing
  across dozens of invocations without any one exceeding the platform ceiling
- a purchase-order flow performs two steps, then `awaitSignal('approval')` with a
  three-day timeout; the run sits at `waiting` costing nothing until a human
  approves it or `impex:tick` fires the timeout

## Anti-patterns

- **do not** call `Http::` or `Mail::` directly for traffic leaving the
  application — send through `Impex::send()` (or `Impex::http()` for ad hoc
  calls) so it lands in the ledger
- **do not** reorder or remove a stream's topics: their order is stored as bits
- **do not** key a stream by anything that can change, such as a SKU: a renamed
  key reads as one subject removed and another added, and breaks subscribers'
  lists. Key by a permanent id and carry the SKU as data
- **do not** offer a per-account stream (each customer's own orders) without
  guarding it: Impex applies a stream's matcher only to filtered subscriptions,
  so an unfiltered or subject-listed one bypasses it. Listen to
  `SubscriptionCreatingActionEvent`, `SubscriptionUpdatingActionEvent` and
  `SubscriptionSubjectsUpdatingActionEvent` and throw a `ValidationException`
  for an unfiltered or listed subscription to it. Bind the account through the
  subscriber's owner, never through the filter
- **do not** load snapshots one subject at a time, or expand a subscription's
  filter into the subjects it covers; both break at catalogue scale

- **do not** call `now()`, `rand()`, `Str::ulid()`, or an unrecorded query
  directly in `handle()` — wrap them in `sideEffect()` or the run will diverge
  on resume
- **do not** subclass an Impex job to add queue middleware — use
  `impex.jobs.middleware`
- **do not** catch `RefactorCircus\Impex\Domains\Run\Support\Suspended` in flow code; it is the
  engine's control flow, and catching it corrupts the run
- **do not** put business logic in `handle()` — it belongs in an action, because
  `handle()` re-runs on every drive while an action runs once
- **do not** pass Eloquent models or closures as action arguments; pass
  identifiers and re-resolve inside the action
- **do not** use a closure for `undoWith()` — the rollback is captured
  when the forward step is recorded, so it must be a class name
- **do not** assume an action runs exactly once because the step is leased: a
  lapsed lease is reclaimable by design, so any action touching a
  non-idempotent upstream still needs its own idempotency key
- **do not** `fanOut()` over an unbounded collection — use `batch()`
- **do not** deploy a changed `handle()` while runs of that flow are live
  without versioning it: declare `public const VERSION` and branch on
  `$this->version()`, or drain the active runs first. Otherwise the replay
  diverges and the run fails with `HistoryMismatchException`
- **do not** reach for `runSync()` or `wait: true` for anything but short flows
  and tests — the gateway times out long before a real flow finishes
- **do not** use `rollbackTogether()` unless the group's steps are genuinely
  independent; reverse order exists because rollbacks usually depend on it
