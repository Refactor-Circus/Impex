<p align="center">
    <img src="art/icon.png" width="160" alt="Impex icon">
</p>

# Impex

Workflow engine and data-flow ledger for Laravel.

Impex runs multi-step work as deterministic, replayable flows with automatic
rollback, and is the application's one way in and out: every webhook received,
API call made, feed uploaded, mail sent and subscriber pushed to goes through a
named channel and lands in the ledger. Subscribers — vendors, marketplaces,
partners — follow streams of change and are pushed only what they asked for.
It is designed for a runtime with a hard execution ceiling, a small queue
message, and no local disk, and for catalogues in the tens of millions.

Impex stands alone. Nothing in it depends on a domain package: any Laravel
application can send through channels, record its mail, receive webhooks, run
flows and offer subscriptions to its own data. A package such as refactor-circus/showroom
uses Impex by registering a stream; Impex does not know it exists.

Impex 2 ships two surfaces and no PHP UI: a JSON API, described by the
committed `openapi.json` and the typed `@refactor-circus/impex-client`
TypeScript package, and an MCP server. Both call the same Actions. The optional
UI is [Atrium 2.1](#ui-atrium-21-optional), which loads Impex's own Atrium
front-end module (built JavaScript in `dist/atrium`) and renders Impex through
that client.

> **Status: v2.1.0.** Everything below is built and tested: engine, ledger,
> JSON API, OpenAPI document, TypeScript client and MCP server.

## Installation

```bash
composer require refactor-circus/impex
php artisan vendor:publish --tag=impex-migrations
php artisan vendor:publish --tag=impex-config
php artisan migrate
```

Impex requires [`refactor-circus/keen`](https://github.com/Refactor-Circus/Keen),
the suite's audit log, and installs it with itself: Keen records Impex's
changes, and Impex serves its history through Keen 4 (see
[HTTP API](#http-api)). Its migrations run with `php artisan migrate`.
Upgrading? See [UPGRADE.md](UPGRADE.md).

The operator API signs in with [Passport](https://laravel.com/docs/passport)
by default (`impex.routes.middleware` is `['api', 'auth:api']`), and
`laravel/passport` comes with Impex. Install it once in the host:

```bash
php artisan passport:install
```

```php
// config/auth.php
'guards' => [
    'api' => ['driver' => 'passport', 'provider' => 'users'],
],
```

```php
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
}
```

Atrium 2.1's page runs Passport's `CreateFreshApiToken`, so the Impex module
reaches the API with Passport's `laravel_token` cookie and no extra setup. An
API client sends a Passport access token as `Authorization: Bearer ...`. To keep
another guard, publish the config and replace `auth:api` in
`impex.routes.middleware`, for example `['api', 'auth:sanctum']`. The inbound
channel endpoints (`impex.routes.channel_middleware`) stay `['api']`: they
authenticate each request with the channel's signing secret.

The JSON API (`impex.routes.enabled`) and the web MCP server
(`impex.mcp.web.enabled`) are on by default, both behind `auth:api`; the local
MCP server (`php artisan mcp:start impex`) is on only while `APP_ENV` is
`local`. Each switch has an env variable: `IMPEX_ROUTES_ENABLED`,
`IMPEX_MCP_WEB_ENABLED`, `IMPEX_MCP_LOCAL_ENABLED`, `IMPEX_AUTHORIZATION_ENABLED`,
`IMPEX_AUDIT_ENABLED` and `IMPEX_CORTEX_ENABLED`.

Put the sweep on the schedule. **Without it, any run that sleeps or waits on a
signal past the queue's delay ceiling never wakes:**

```php
$schedule->command('impex:tick')->everyMinute();
```

The package registers this itself when `impex.timers.enabled` is not `false`.
It is also the repair pass: it reclaims step and batch item leases whose worker
died, and queues subscription detection and deliveries a lost job never ran.
Schedule `impex:prune` yourself, daily.

On Vapor/Lambda, point the artifact disk at S3 and the lock store at Redis or DynamoDB:

```php
'artifacts' => ['disk' => 's3'],
'cache' => ['store' => 'dynamodb'],
```

## Writing a flow

```php
use RefactorCircus\Impex\Domains\Flow\Support\Flow;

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

Register it:

```php
// config/impex.php
'flows' => [
    'extract-products' => \App\Flows\ExtractProductsFlow::class,
],
```

An action is any container-resolvable class with a public `execute()`:

```php
final class FetchPricing
{
    public function __construct(private readonly PricingClient $client) {}

    public function execute(array $hits): array
    {
        return $this->client->quote(array_column($hits, 'sku'));
    }
}
```

## Running one

```php
use RefactorCircus\Impex\Facades\Impex;

$run = Impex::run('extract-products', ['drill bits', 50], idempotencyKey: $requestId);

$run->status;              // RunStatus::Pending — nothing runs inline
Impex::result($run);       // the flow's return value, once completed
```

```bash
php artisan impex:run extract-products --argument="drill bits" --argument=50
```

Or schedule it, by slug:

```php
'schedule' => ['extract-products' => '0 * * * *'],
```

## How replay works

`handle()` is re-executed from the top on every resume. Each DSL call is keyed
by its position in the replay, and a step already recorded returns its stored
result rather than running again. So `handle()` must be deterministic — wrap
anything you cannot recompute:

```php
$stamp = $this->sideEffect('started-at', fn () => now()->toIso8601String());
```

A divergence fails the run with `HistoryMismatchException` rather than
corrupting it. See `resources/boost/skills/impex-development/references/determinism.md`.

## Long work

A Lambda timeout cannot be caught, so an action that may run long stops *before*
the ceiling and checkpoints:

```php
use RefactorCircus\Impex\Domains\Flow\Support\ResumableAction;

final class SeedProducts extends ResumableAction
{
    public function execute(string $query): mixed
    {
        $cursor = $this->cursor();

        foreach ($this->pages($query, $cursor) as $page) {
            $this->seed($page->items());
            $cursor = $page->lastKey();

            if ($this->shouldYield()) {
                return $this->yieldTo($cursor);
            }
        }

        return ['seeded' => $this->total];
    }
}
```

The engine stores the cursor, releases the lease, and re-dispatches the same
step — same sequence, so the replay never notices. Yielding the same cursor
twice, or exceeding `max_resumptions`, fails loudly rather than looping.

## Fanning out

Two primitives, because they scale differently. Replay is O(history) per drive,
so N per-item steps cost roughly N²/2 step-row reads across a run:

```php
// Up to impex.limits.fan_out_max (default 100). One recorded step per item, so
// items retry and roll back individually and results come back in order.
$products = $this->fanOut($hits, fn (array $hit) => $this->action(FetchProduct::class, $hit['sku']))
    ->keyBy(fn (array $hit): string => $hit['sku'])   // optional; tolerates re-ordering
    ->run();
```

```php
// Unbounded. ONE step in the replay history whatever the item count, with
// per-item state in impex_batch_items — a table the replay never reads.
$summary = $this->batch(ProductSearchSource::class, $query)
    ->using(EnrichProduct::class)
    ->chunk(500)
    ->allowFailures(0.02)
    ->run();
// ['batch_id' => '01JQ…', 'total' => 1000000, 'succeeded' => 999812, 'failed' => 188]

foreach (Impex::batchItems($summary['batch_id']) as $item) {
    // streamed, never held in memory
}
```

A batch source hands back a cursor rather than a generator, because generators
cannot be serialized across invocations and seeding a large source will span
more of them than any one may live for:

```php
final class ProductSearchSource implements BatchSource
{
    public function __construct(private readonly string $query) {}

    public function chunk(?string $cursor, int $size): BatchChunk
    {
        $page = Product::search($this->query)->after($cursor)->take($size)->get();

        if ($page->isEmpty()) {
            return BatchChunk::last();
        }

        return BatchChunk::of(
            $page->map(fn (Product $p) => new BatchChunkItem($p->sku, ['sku' => $p->sku]))->all(),
            $page->last()->sku,
        );
    }
}
```

`fanOut` over more than the cap raises `FanOutTooLargeException` pointing at
`batch()`. What `batch` costs you: no per-item rollback, no positional
results, no per-item signals.

Batch items are leased while they run. If a worker dies mid-item, `impex:tick`
reclaims the item once its lease lapses and counts the attempt, so an item that
keeps killing its worker fails instead of blocking its batch. `ProcessBatchItem`
implements Laravel's `Interruptible`: when the worker times it out (`SIGALRM`,
Laravel 13.34+ with `pcntl`) it gives the item up at once for an immediate
retry, rather than waiting out the lease. A graceful `SIGTERM` lets it finish.

## Job middleware

Give Impex's queued jobs your own queue middleware by job class, with `*` for
all of them:

```php
// config/impex.php
'jobs' => [
    'middleware' => [
        '*' => [\App\Queue\TagWithTenant::class],
        \RefactorCircus\Impex\Jobs\DeliverSubscription::class => [
            [\Illuminate\Queue\Middleware\RateLimited::class, 'impex-deliveries'],
        ],
    ],
],
```

An entry is a middleware class, `[class, ...constructor arguments]`, or a
`RefactorCircus\Impex\Contracts\JobMiddlewareFactory` that builds middleware from the job
in hand — a lock keyed by the subscription a delivery is for, say. It is read
when the job runs, and applies to `DriveRun`, `ExecuteStep`, `SeedBatch`,
`ProcessBatchItem`, `DetectStream`, `DeliverSubscription` and
`ExportSubscription`.

## The ledger

Every payload crossing the boundary is recorded, in both directions: one row per
crossing, with its channel, endpoint, status, duration, size and a sha256 of
the body, linked to the run, step or subscription delivery that caused it. A
failed crossing is recorded too — a timeout or a refused connection is the one
someone opens the ledger to find. Rows are written with a single insert and no
per-row model events (`MessageRecorded` still fires), because at scale this is
the hottest table in the application.

Which bodies are kept is each channel's `body_policy`: `all`, `failures` or
`none`. Bodies up to the artifact threshold are kept whole in the row, larger
ones on the artifact disk, and binary ones as base64; `Impex::body($message)`
reads any of them back.

## Channels

A channel is a named way in or out. Applications define them in
`impex.channels`; others are stored at runtime — a subscriber's webhook
endpoint, an integration an operator adds — through the API or MCP. A stored
channel of the same name wins over a configured one.

Inbound:

```php
'channels' => [
    'supplier-feed' => [
        'signing_secret' => env('IMPEX_SUPPLIER_SECRET'),
        'signature_header' => 'X-Signature',
        'idempotency_header' => 'X-Request-Id',
        'flow' => 'extract-products',
        'store_headers' => ['content-type', 'x-request-id'],
    ],
],
```

`POST /impex/channels/supplier-feed` validates the signature, records the
request, responds `202`, and queues the bound flow. A request with a bad
signature is still recorded — it is evidence of what an upstream sent — but
starts no run. Only the headers you name are stored, because webhook headers
routinely carry credentials. `signature_validator` picks the scheme:
`HmacSha256Validator` (the default) or `StandardWebhooksValidator`
(standardwebhooks.com, with a replay window). Every secret in
`credentials.secrets` is accepted beside `signing_secret`, so a sender can
rotate without a gap.

Outbound, through a transport — `http`, `mail`, `file`, or one you register:

```php
'carrier-api' => [
    'direction' => 'outbound',
    'transport' => 'http',
    'options' => ['url' => 'https://api.carrier.test/rates', 'timeout' => 5],
    'credentials' => ['signing_secret' => env('CARRIER_SECRET')],
    'body_policy' => 'failures',
],
```

```php
$receipt = Impex::send('carrier-api', ['zip' => '90210']);   // an array is encoded
$receipt = Impex::send('ops-mail', ['sku' => $sku]);          // the channel's mail handler builds the mail
$receipt = Impex::send('partner-sftp', new OutboundMessage(body: $json, id: 'catalogue'));

$receipt->successful; // a 500 or a timeout is a failed receipt, not an exception
```

Every channel carries JSON only, whatever its transport. Inbound, a request
whose content type is not `application/json`, `application/*+json` or
`application/x-ndjson` is a `415` and a body that does not parse as its type a
`422`, both recorded as failed and starting no flow. Outbound, a payload that
is not valid JSON throws `NonJsonPayloadException` before anything leaves, and
one without a content type is sent as `application/json`. A payload too large
to hold goes as a `stream` of JSON or NDJSON, checked as it is written: the
first invalid byte fails the send with its offset, and a file drop is moved
into place only once all of it was JSON. A mail channel sends a JSON payload too:
its `options.handler`, a `MailHandler`, builds the Mailable from it
(`DefaultMailHandler` when unset), and the ledger records the payload, so a
mail can be replayed. See [Channels](docs/18-channels.md#mail-handlers).

An HTTP send through a channel with a secret is signed (Standard Webhooks by
default: `webhook-id`, `webhook-timestamp`, `webhook-signature`, under every
secret the channel holds). An endpoint someone outside the application
supplied — a subscriber's URL — is guarded: it must be https and may not
resolve to a private or reserved address, and the request is pinned to the
address that was checked. Register a transport with
`Impex::transports()->extend('sqs', fn ($app) => $app->make(SqsTransport::class))`.

`Impex::http()` and `Impex::record()` still record calls made outside a
channel, as they went over the wire and in any format. They are not channel
sends, so the JSON-only rule does not apply; their messages replay only when
the body is JSON and the channel they name is still configured:

```php
Impex::http('vendor-api', $runId, $stepId)->post('https://vendor.test/quote', $payload);

Impex::record(channel: 'sftp-drop', endpoint: 'sftp://partner.test/out.csv', body: $csv);
```

### Mail

Impex records only the mail it sends through a `mail` channel (a JSON payload
and the channel's mail handler). The application's own mail, notifications
and password resets are not in the ledger.

## Subscriptions

Subscribers follow **streams** of change through **subscriptions**, and are
pushed only the subjects and topics they chose — or pull them from a feed.

A package registers a stream. A *snapshot* stream (products, manufacturers) is
touched when subjects may have changed; Impex loads them, hashes each topic's
slice, and turns only real changes into events. An *append* stream (orders)
publishes discrete events, each delivered as it is.

```php
final class ManufacturerStream extends AbstractStream
{
    public function key(): string { return 'manufacturers'; }

    public function topics(): array { return ['profile', 'certifications']; }   // append only

    public function snapshots(array $keys): array
    {
        // One query per chunk, never one per key.
        return Manufacturer::whereIn('code', $keys)->get()->mapWithKeys(fn ($m) => [$m->code => $m->toSnapshot()])->all()
            + array_fill_keys($keys, null);
    }
}

Impex::streams()->register(ManufacturerStream::class);
Impex::streams()->register(PriceStream::class, when: fn (): bool => $this->sharesPrices()); // offered only while true, asked on every read

Impex::streams()->touch('manufacturers', ['ACME', 'GLOBEX']);                 // after a save
Impex::streams()->publish('orders', $order->number, 'order.shipped', $payload); // an append stream
```

Subscribers authenticate as OAuth clients on their own API, under
`/impex/subscriber`. `impex.routes.subscriber_middleware` defaults to
`['api', CheckToken::class]` (Passport's `Laravel\Passport\Http\Middleware\CheckToken`),
which verifies the bearer token, client-credentials or user alike; the
subscriber is then found by the token's client. Replace it with your own OAuth
middleware if you like, such as `['api', 'auth:api']` for user tokens alone,
but never with `['api']` alone, which verifies no token:

```http
POST /impex/subscriber/subscriptions
{"stream": "showroom.products", "topics": ["pricing", "assets"],
 "filter": {"categories": ["power-tools"]}, "format": "slice",
 "endpoint": {"url": "https://vendor.example.com/hooks"}}
```

The response carries the signing secret, once. Deliveries are batched — up to
`delivery.batch` events per request, one subject's changes folded into one
entry — in order, one request in flight per subscription, and the cursor moves
only when the endpoint answers 2xx. Failures back off exponentially with
jitter; `breaker_threshold` failures in a row switch the subscription off
(`SubscriptionDisabled`) until it is resumed. A subject that moves into a
subscription's scope is sent whole; one that leaves it, or is deleted, is sent
as `removed`.

Without an endpoint a subscription is feed-only:
`GET /impex/subscriber/subscriptions/{id}/events?after={cursor}`. A new
subscriber can ask for a full export (`POST …/export`), which writes every
subject the subscription covers to one file and moves the cursor past it.

Operators manage subscribers and subscriptions over the operator API and MCP.
Built for scale: nothing on the write path is per subscriber,
filters are matched as rules rather than expanded, fan-out writes one narrow
row per match, and payloads are built at send time — never copied per
subscriber.

## HTTP API

```
GET    impex/flows                        POST   impex/flows/{flow}/runs
GET    impex/runs                         GET    impex/runs/{run}
POST   impex/runs/{run}/cancel            POST   impex/runs/{run}/retry
GET    impex/runs/{run}/steps             POST   impex/runs/{run}/signals
GET    impex/runs/{run}/owners            POST   impex/runs/{run}/owners
DELETE impex/runs/{run}/owners/{owner}
GET    impex/messages                     GET    impex/messages/{message}
GET    impex/messages/{message}/body      POST   impex/messages/{message}/replay
GET    impex/channels                     POST   impex/channels
GET    impex/channels/{name}              PATCH  impex/channels/{channel}
DELETE impex/channels/{channel}           POST   impex/channels/{channel}/rotate-secret
POST   impex/channels/{channel}           (receive, signature-authenticated)
GET    impex/streams
GET    impex/subscribers                  POST   impex/subscribers
GET    impex/subscribers/{subscriber}     PATCH  impex/subscribers/{subscriber}
DELETE impex/subscribers/{subscriber}     POST   impex/subscribers/{subscriber}/subscriptions
GET    impex/subscriptions                GET    impex/subscriptions/{subscription}
PATCH  impex/subscriptions/{subscription} DELETE impex/subscriptions/{subscription}
POST   impex/subscriptions/{subscription}/ping|export|rotate-secret|subjects
GET    impex/subscriptions/{subscription}/events|deliveries
GET    impex/stats                        GET    impex/search?q=
GET    impex/settings-summary
GET    impex/history
```

The subscriber API serves `streams` and the `subscriptions` routes again under
`impex/subscriber`, scoped to the calling subscriber. See
[HTTP API](docs/09-api.md).

Three read endpoints serve a dashboard, so a UI never computes them itself:

| Endpoint | Name | Answers |
| --- | --- | --- |
| `GET impex/stats` | `impex.stats.show` | Runs per status (every status, zero-filled), the active run count, the five latest failed runs, and inbound and outbound message counts over the last 24 hours (`messages` is `null` when the caller may not list messages) |
| `GET impex/search?q=` | `impex.search.index` | Runs whose flow contains `q` or whose id starts with it, newest first, as a plain run collection; `limit` is 1–25, default 5 |
| `GET impex/settings-summary` | `impex.settings-summary.show` | The effective `retention`, `limits` and `artifacts` settings and `preview_bytes`, a fixed list of keys and nothing a host adds |

Stats and search ask `viewAny` on `RunModel`; the settings summary needs
`impex.settings.view`. With `impex.authorization.enabled` on, the counts, failures and
search cover only the caller's own runs and those runs' messages, unless they
hold `impex.runs.view`.

Run listing filters on `status`, `flow`, `trigger`, `owner_type`+`owner_id`,
`tag[key]=value`, `since`, `until`, and `parent`, with cursor pagination.
Triggering answers `202` with the run — never inline execution. A broken rule
(a disabled flow, a signal to a finished run) answers `409` with its message.
`GET impex/history` (`impex.history.index`) lists Impex's audit entries,
newest first. Keen serves it in Impex's own route group, where Impex
registers it with `Keen::historyRoutes('impex')`, behind `impex.routes.middleware`, while
`impex.keen.history.routes` is on (the default), and decides who may read it:
the whole history needs `impex.audit.view`, one record's history `view` on
the record. With `impex.audit.enabled` off it answers `404` (`Auditing is
turned off for this package.`).

Every endpoint is one line: validation rules come from an Action's static
`rules()`, and the request's `persist()` calls that same Action. The MCP surface
calls the same Actions, so the two cannot drift.

**These endpoints sign in with Passport by default.** `impex.routes.middleware`
is `['api', 'auth:api']` (see [Installation](#installation)): they trigger and
cancel workflows and read every payload that has crossed the boundary, so a
guest gets `401`. Replace `auth:api` there to use another guard.

With `impex.authorization.enabled` on (the default), every API call and MCP tool acts as the
authenticated user: they list only the runs they own, own the runs they start,
and each call is checked against the model policies in `impex.policies`. By
default a run's owners may do anything with it and its steps, owners, signals
and messages follow it. Replace a policy by pointing its model at your own
class. Turned off (`IMPEX_AUTHORIZATION_ENABLED=false`), every signed-in caller
passes Impex's ability checks and may do everything; the route middleware still
authenticates them. Do that only for a trusted operator surface. A published
v2.0 config whose `authorization` is a plain boolean is still read. The inbound
channel endpoints stay signature-authenticated, never user-authorized. See [Ownership](docs/08-ownership.md#authorizing-the-api).

Every table name is configurable under `impex.tables`, keyed by a short name
(`'runs' => 'impex_runs'`). Rename before running the migrations; a published
config that lists only some tables keeps the defaults for the rest.

## OpenAPI and TypeScript client

The operator API is described by `openapi.json`, an OpenAPI 3.1 document
committed at the package root. Every operation's `operationId` is its route
name (`impex.runs.index`, `impex.stats.show`, ...), and the success responses
of the run, message, flow, channel, subscription, stats, search and settings
summary operations carry their resources' schemas.

`client/` holds `@refactor-circus/impex-client`, a typed fetch client generated
from that document with `openapi-typescript` and wrapped around `openapi-fetch`:

```ts
import { createImpexClient } from '@refactor-circus/impex-client';

const impex = createImpexClient({ baseUrl: 'https://app.test/impex' });

const { data: stats } = await impex.GET('/stats');
const { data: runs } = await impex.GET('/search', { params: { query: { q: 'import' } } });
```

It ships TypeScript source, with no build step, and is not on an npm registry:
pin it as a git dependency on the Impex release tag, with a package manager
that can install a subfolder (pnpm: `github:refactor-circus/impex#v2.1.0&path:/client`).
See [client/README.md](client/README.md).

Both are generated, never edited by hand. After changing a route, a request or
a resource, regenerate them and commit the result:

```bash
composer client:generate
```

It exports `openapi.json` through Scramble from the Testbench workbench, runs
`npm ci` and `npm run generate` in `client/`, and writes
`client/openapi.sha256`. A Pest test fails when a fresh export differs from
`openapi.json` or the checksum does not match it, and the CI `client` job
regenerates everything and fails on any diff. Scramble is a development
dependency only; nothing in `src/` or `config/` uses it.

## MCP

The same operations over MCP as over HTTP. Both surfaces call one Action, so
they cannot drift — an arch test fails if an Action gains an HTTP route without
a tool.

```php
// config/impex.php
'mcp' => [
    'web' => [
        'enabled' => filter_var(env('IMPEX_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'route' => 'mcp/impex',
        'middleware' => ['api', 'auth:api'],
    ],
    'local' => [
        'enabled' => filter_var(env('IMPEX_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
        'handle' => 'impex',
    ],
],
```

The web server is on by default at `/mcp/impex`, behind Passport's `auth:api`
like the JSON API; replace that guard if you use another, but always keep an
authentication middleware, since the server triggers and cancels workflows and
reads every recorded payload. The local server (`php artisan mcp:start impex`)
is on only while `APP_ENV` is `local`.

The server lists two entry points, `search_tools` and `execute_tools`, with
the thirty-seven Impex tools of `ImpexServer::TOOLS` behind them: `list-flows-tool`, `run-flow-tool`, `list-runs-tool`,
`show-run-tool`, `cancel-run-tool`, `retry-run-tool`, `list-run-steps-tool`,
`signal-run-tool`, `list-run-owners-tool`, `attach-run-owner-tool`,
`detach-run-owner-tool`, `list-messages-tool`, `show-message-tool`,
`show-message-body-tool`, `replay-message-tool`; the channel
tools `list-channels-tool`, `show-channel-tool`, `create-channel-tool`,
`update-channel-tool`, `delete-channel-tool`, `rotate-channel-secret-tool`; the
subscription tools `list-streams-tool`, `list-subscribers-tool`,
`show-subscriber-tool`, `create-subscriber-tool`, `update-subscriber-tool`,
`delete-subscriber-tool`, `list-subscriptions-tool`, `show-subscription-tool`,
`create-subscription-tool`, `update-subscription-tool`,
`delete-subscription-tool`, `ping-subscription-tool`,
`export-subscription-tool`, `update-subscription-subjects-tool`,
`list-subscription-events-tool`, `list-deliveries-tool`. Keen's history
tool, `list-impex-history-tool`, joins them in `ImpexServer::createContext()`
while `impex.keen.history.mcp` and `impex.audit.enabled` are on. See [MCP](docs/10-mcp.md).

The server's instructions tell an agent the things it cannot infer from the
schema: that `run-flow-tool` is asynchronous and `show-run-tool` must be polled, that a
`waiting` run is blocked on a signal, that payloads are never inlined in
listings, and how channels, streams, subscriptions and deliveries fit together.

The stats, search and settings summary endpoints have no tools: they are
dashboard aggregates, declared as exceptions to the parity rule, and agents use
`list-runs-tool` and its filters instead.

## Cortex

Cortex offers Impex to its agents on its own: when [`refactor-circus/cortex`](https://github.com/Refactor-Circus/cortex) 3 is installed, it reads Impex's MCP server and tools from the suite's package registry. Impex does not depend on Cortex, and nothing needs registering in your app; `impex.cortex.*` controls what Cortex offers.

- **Agents can run workflows.** Every Impex MCP tool joins Cortex's tool registry as `impex__{tool}` (`impex__list-runs-tool`, `impex__run-flow-tool`, `impex__signal-run-tool`, ...), so an agent can start, inspect and control runs. Use that name wherever Cortex asks for a tool (an agent's tool list, `GET /cortex/tools`); the Impex MCP server, `impex.cortex.tools` and published description overrides keep the bare names. They are tagged with the server name (`impex`), so they filter together in the Cortex dashboard.
- **Instructions and descriptions can change without a deploy.** The server is registered with Cortex as `impex`, so its instructions get Cortex's versioned, publishable overrides, and so does each tool's description. Published overrides are served both to MCP clients (for example at `/mcp/impex`) and to agents.

```php
// config/impex.php
'cortex' => [
    'enabled' => filter_var(env('IMPEX_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN), // false keeps Impex out of Cortex
    'server' => 'impex',    // the MCP server whose tools are offered
    'tools' => null,        // null for every tool, or a list of bare names ('list-runs-tool')
],
```

About how it works:

- **Cortex 4 does the work:** Impex names no Cortex class and Cortex is only a development dependency of Impex (for its own tests). Without Cortex, these keys do nothing.
- **Your config wins:** a server or tool name you registered with Cortex yourself, for example in your own `config/cortex.php`, keeps its registration.
- **Tool list from the server:** the tools come from `ImpexServer::TOOLS`, which is also the catalog the server serves, so a tool added to Impex reaches Cortex without any change in your app. Cortex 4 reads the tools the server's context really serves, so Keen 4's history tool reaches agents as `impex__list-impex-history-tool` while `impex.keen.history.mcp` is on.

## UI: Atrium 2.1 (optional)

Impex ships no PHP UI. [Atrium 2.1](https://github.com/Refactor-Circus/Atrium)
is the optional one; the module is built against its SDK for shared API `2.0`,
and Atrium 2.0 refuses it. Impex ships its Atrium front-end module: the pages for
runs, the ledger, flows, channels and subscriptions, the dashboard widgets,
search and the settings panel, built from `atrium/` into the committed
`dist/atrium/` (JavaScript and CSS only) and declared in `composer.json` under
`extra.atrium`. Atrium discovers it from Composer's metadata and injects it into
its page; the module calls this package's JSON API through
`@refactor-circus/impex-client`. Install and configure Atrium on its side; its
settings live under `atrium.integrations.impex.*`, and Impex itself needs none.
Hosts never run Node.

What Impex adds to Atrium is declared in a static JSON manifest,
`atrium/src/integration.json` (Atrium's integration schema, version 1): the
`impex.atrium` feature, the nav items (Runs carries the `impex.active-runs`
badge), the three dashboard widgets, the settings panel, the `impex` search
source, the ten screens, and the `impex.run-link` hook, a "Run" section that
Impex adds to other packages' screens (by default Showroom's
`showroom.transfers` row actions; a host replaces the placement with
`atrium.integrations.impex.run_link.screens`). The build validates it and
copies it to `dist/atrium/integration.json`, which `extra.atrium.integration`
points Atrium at. To change what Impex declares, edit
`atrium/src/integration.json` and rebuild; every screen, widget and hook key it
names must be registered by `atrium/src/atrium.ts` (`atrium/test/integration.test.ts`
checks).

To change the module, edit `atrium/` and rebuild it with pnpm 10.18:
`pnpm -C atrium install`, `pnpm -C atrium typecheck`, `pnpm -C atrium test`,
`pnpm -C atrium build`, then commit `dist/atrium/`. A Pest test fails when the
committed build is older than its sources, and the CI `ui` job rebuilds and
diffs it. The module's components compose Nuxt UI (`UTable`, `UForm`,
`UButton`, `ULink`, ...) and the SDK's `Atrium*` components, never raw
`<table>`, `<button>`, `<input>` or `<a href>`; `atrium/test/nuxt-ui-guard.test.ts`
enforces it.

A message's page retries it unchanged or edited. Only a JSON body can be
edited, and only in a form (typed fields, nested objects as sections, arrays
of objects as tables of rows to edit, add, delete and reorder), never as raw
text; the form writes the edit back in the body's own layout. Before sending,
it lists what changed in plain words ("lines row 1 qty: 2 → 3"). See
[Replaying a message](docs/07-ledger.md#replaying-a-message).

What a viewer sees follows the API's own authorization: `impex.routes.middleware`
(`auth:api` by default, which Atrium 2.1's Passport cookie satisfies) decides who may call it, and with `impex.authorization.enabled` on each call is checked
against the policies in `impex.policies` and scoped to the caller's own runs.
Operators who should see every run hold `impex.runs.view` (and
`impex.messages.view`); see [Permissions](#permissions).

Impex needs nothing from Atrium at run time: it is no Composer dependency,
and an arch test checks that no Impex class uses one. See [Dashboard](docs/11-dashboard.md).

> **Gate the API carefully.** It reads every payload that has crossed your
> application boundary.

## Child workflows

```php
$billing = $this->child('provision-billing', $customerId)
    ->closePolicy(ChildClosePolicy::Cancel)
    ->run();
```

A child is a run in its own right — own history, own rollback, own row —
linked by `parent_run_id`. The parent parks on it like any other step. A failed
child unwinds the parent, after rolling back itself.

## Versioning

```php
final class ExtractProductsFlow extends Flow
{
    public const VERSION = 'v2';

    public function handle(string $query): array
    {
        if ($this->version() === 'v1') {
            // the path runs already in flight began with
        }
    }
}
```

Every run records the version it started under, so one class serves both the
runs in flight and the new ones. Repointing a slug at a *different* class is
refused on the next drive rather than replayed into the wrong code.

## Deadlines

```php
Impex::run('extract-products', [$query], expiresAt: 3600);

$this->action(FetchPricing::class, $skus)->expiresAt(now()->addMinutes(10))->run();
```

Enforced by `impex:tick`, not in-process — a step that has handed control to an
upstream call cannot check a clock. A lease stops a *killed* invocation wedging
a run; a deadline stops a *hung* one running forever.

## Signals

```php
$decision = $this->signal('approval')
    ->timeoutAfter(now()->addDays(3))
    ->default(['approved' => false])
    ->wait();
```

```php
Impex::signal($run, 'approval', ['approved' => true], idempotencyKey: $eventId);
Impex::signalIfRunning($run, 'approval');   // false if the run already finished
```

```bash
php artisan impex:signal 01JQ7X… approval --payload='{"approved":true}'
```

A signal is accepted by any unfinished run and is **held** if it arrives before
the flow reaches its wait, so there is no race with the run's own progress.
Signalling a finished run throws rather than writing a row nothing will consume.
A timed out wait is recorded as skipped, so `null` from a real payload stays
distinguishable from nobody answering.

Find the run with `RunModel::query()->signalable()` — `running()` would miss exactly
the runs parked waiting for one.

## Long waits

```php
$approval = $this->awaitSignal('approval', timeout: now()->addDays(3));

$this->sleepUntil(now()->addWeek());
```

Both become rows in `impex_timers`, swept by `impex:tick`, because SQS caps
message delay at 15 minutes. A waiting run costs nothing while it waits.

Deliver a signal from anywhere:

```php
Impex::signal($run, 'approval', ['approved' => true], idempotencyKey: $eventId);
```

## Ownership

No user, team, or customer tables ship with this package — the host app decides
what those are. Any model can own a run, in any role:

```php
Impex::run('extract-products', [$query], owners: [
    'customer' => $customer,
    'team' => $team,
    'user' => $user,
]);

RunModel::query()->whereOwnedBy($customer)->active()->get();
RunModel::query()->whereOwnedByAny([$team, $user])->get();
```

## Permissions

With `impex.authorization.enabled` on (the default), every API call and MCP tool asks
the policies in `impex.policies`. Ownership is always an allow of its own: a
run's owners may do anything with it (and its steps, owners, signals, timers,
batches, messages and artifacts), and whoever created a channel or subscriber
may manage it and its subscriptions and deliveries. Everyone else needs an
`impex.*` ability, which allows the action on every record and lifts the
"only your own" limit from the matching listing. Impex has no organization of
its own, so abilities are checked globally (no scope).

Impex defines these abilities in Keystone's `Abilities`
(`RefactorCircus\Impex\Support\Authorization\ImpexAbilities`):

| Ability | Allows | Granted to |
|---|---|---|
| `impex.runs.view` | Viewing and listing every run, with its steps, owners, signals and timers; search and the dashboard stats over every run | `admin` |
| `impex.runs.start` | Starting flow runs (the starter owns the run), and listing the runs they own | `admin` |
| `impex.runs.signal` | Signalling any run | `admin` |
| `impex.runs.cancel` | Cancelling any run | `admin` |
| `impex.runs.retry` | Retrying any failed run | `admin` |
| `impex.runs.share` | Attaching and detaching any run's owners | `admin` |
| `impex.batches.view` | Viewing every batch and its items | `admin` |
| `impex.messages.view` | Viewing and listing every ledger message, those bound to no run included, with its full body (`GET impex/messages/{message}/body`) | `admin` |
| `impex.messages.replay` | Replaying a failed ledger message (an error, an answer of 400 or more, a bad signature, or an inbound message whose run failed), unchanged or edited | `admin` |
| `impex.messages.replay-any` | Replaying any ledger message, one that succeeded included, unchanged or edited | nobody |
| `impex.artifacts.view` | Viewing every stored artifact | `admin` |
| `impex.flows.view` | Viewing the flow catalogue and its overrides | `admin`, `member` |
| `impex.channels.view` | Viewing and listing every channel, the configured ones included | `admin` |
| `impex.channels.create` | Creating channels at runtime | `admin` |
| `impex.channels.update` | Editing any stored channel and rotating its signing secret | `admin` |
| `impex.channels.delete` | Deleting any stored channel | `admin` |
| `impex.streams.view` | Listing the streams on the operator API and over MCP | `admin` |
| `impex.subscribers.view` | Viewing and listing every subscriber | `admin` |
| `impex.subscribers.create` | Registering subscribers | `admin` |
| `impex.subscribers.update` | Editing any subscriber | `admin` |
| `impex.subscribers.delete` | Deleting any subscriber | `admin` |
| `impex.subscriptions.view` | Viewing and listing every subscription, with its feed | `admin` |
| `impex.subscriptions.create` | Creating a subscription for any subscriber | `admin` |
| `impex.subscriptions.update` | Editing, pinging and rotating the secret of any subscription, and changing its subjects | `admin` |
| `impex.subscriptions.delete` | Deleting any subscription | `admin` |
| `impex.subscriptions.export` | Exporting any subscription in full | `admin` |
| `impex.deliveries.view` | Viewing every subscription's deliveries | `admin` |
| `impex.settings.view` | Reading the engine's retention, limits and artifact settings (the Atrium settings panel) | `admin` |
| `impex.audit.view` | Reading Impex's whole history (`GET impex/history`, the history tool); one record's history needs `view` on it instead | `admin` |

`admin` gets every ability but `impex.messages.replay-any`: Impex has no
purge, no install-wide setting it changes and no token it issues, but
replaying a message that succeeded sends it a second time, so no role holds
that one until you grant it. `member` gets the
flow catalogue, the one thing an ordinary user browses; members still see and
act on what they own. The Atrium widgets follow the stats endpoint
(`impex.runs.view`, plus `impex.messages.view` for message volume) and its
screens show their no-access state on a `403`.

With refactor-circus/guardian installed, `php artisan guardian:sync-permissions`
creates these permissions; new built-in roles get their `grantTo` abilities,
existing roles get them only when you grant them. Without a role store,
Keystone asks your Gate, so define them there:

```php
Gate::define('impex.runs.view', fn (User $user): bool => $user->is_operator);
// or grant everything Impex defines to operators:
Gate::before(fn (User $user, string $ability) => str_starts_with($ability, 'impex.') && $user->is_operator ? true : null);
```

## Events

Impex fires three families of events:

- **Engine events** describe what a run does as it executes: `RunStarted`, `RunCompleted`, `RunFailed`, `StepCompleted`, `StepFailed` and `MessageRecorded`.
- **Model events** fire for every Eloquent lifecycle hook of every Impex model, one class per hook.
- **Action events** are a start and a finish event for every action, whether it runs from code, the HTTP API, MCP or a Cortex agent.

### Model events

Every model fires `retrieved`, `creating`, `created`, `updating`, `updated`, `saving`, `saved`, `deleting`, `deleted` and `replicating`:

- **Models:** `RunModel`, `RunStepModel`, `RunOwnerModel`, `ArtifactModel`, `BatchModel`, `BatchItemModel`, `MessageModel`, `SignalModel`, `TimerModel`, `FlowOverrideModel`.
- **Naming:** they live in their model's domain, `RefactorCircus\Impex\Domains\{Domain}\Events`, and are named `{Entity}{Hook}Event` (the model name without its `Model` suffix), e.g. `RunCreatingEvent` or `RunStepCreatedEvent`.
- **Payload:** the model is a typed property (`$event->run`, `$event->runStep`, ...) and is also available as `$event->model()`, alongside `$event->hook()`.
- **Timing:** they fire synchronously, as Eloquent's own do. A `creating`, `updating`, `saving` or `deleting` listener that returns `false` stops the write.

Some engine writes are atomic query-builder updates, so that two workers can never both win. Eloquent does not turn those statements into model events. They are:

- claiming (leasing) a step or batch item, and releasing it
- failing steps whose deadline has passed
- firing due timers in bulk

Everything else, including run status changes and recording a step's outcome, goes through Eloquent and fires model events. For the moments the atomic updates cover, listen to the engine events instead.

### Action events

Every action dispatches two events:

- **Start:** `…ingActionEvent`, before any work. It carries the input.
- **Finish:** `…edActionEvent`, after the surrounding transaction commits and only on success. It carries the result.

An action that throws fires its start event only. Each action does its writes in one database transaction, so one that fails part-way leaves nothing behind. Each action and its two events live in the same domain: `RefactorCircus\Impex\Domains\{Domain}\Actions` and `RefactorCircus\Impex\Domains\{Domain}\Events`.

Starting a flow is named `FlowRunningActionEvent` / `FlowRanActionEvent`, so it does not clash with the engine's `RunStarted`. `FlowRan` marks the run being accepted. `RunStarted` marks it actually beginning, later, on the queue.

| Action | Start (carries) | Finish (carries) |
| --- | --- | --- |
| `AttachRunOwnerAction` | `RunOwnerAttachingActionEvent` (`run`, `data`) | `RunOwnerAttachedActionEvent` (`run`, `owner`) |
| `CancelRunAction` | `RunCancellingActionEvent` (`run`, `reason`) | `RunCancelledActionEvent` (`run`) |
| `DetachRunOwnerAction` | `RunOwnerDetachingActionEvent` (`run`, `owner`) | `RunOwnerDetachedActionEvent` (`run`, `ownerType`, `ownerId`, `role`) |
| `ListChannelsAction` | `ChannelsListingActionEvent` (none) | `ChannelsListedActionEvent` (`channels`) |
| `ListFlowsAction` | `FlowsListingActionEvent` (none) | `FlowsListedActionEvent` (`flows`) |
| `ListMessagesAction` | `MessagesListingActionEvent` (`filters`, `viewer`) | `MessagesListedActionEvent` (`messages`, `viewer`) |
| `ListRunOwnersAction` | `RunOwnersListingActionEvent` (`run`) | `RunOwnersListedActionEvent` (`run`, `owners`) |
| `ListRunStepsAction` | `RunStepsListingActionEvent` (`run`, `filters`) | `RunStepsListedActionEvent` (`run`, `steps`) |
| `ListRunsAction` | `RunsListingActionEvent` (`filters`, `viewer`) | `RunsListedActionEvent` (`runs`, `viewer`) |
| `RetryRunAction` | `RunRetryingActionEvent` (`run`) | `RunRetriedActionEvent` (`run`) |
| `RunFlowAction` | `FlowRunningActionEvent` (`slug`, `data`, `trigger`, `owner`) | `FlowRanActionEvent` (`run`) |
| `SearchRunsAction` | `RunsSearchingActionEvent` (`data`, `viewer`) | `RunsSearchedActionEvent` (`runs`, `viewer`) |
| `ShowMessageAction` | `MessageShowingActionEvent` (`message`) | `MessageShownActionEvent` (`message`) |
| `ShowRunAction` | `RunShowingActionEvent` (`run`) | `RunShownActionEvent` (`run`) |
| `ShowRunStatsAction` | `RunStatsShowingActionEvent` (`viewer`, `withMessages`) | `RunStatsShownActionEvent` (`stats`, `viewer`) |
| `ShowSettingsSummaryAction` | `SettingsSummaryShowingActionEvent` (none) | `SettingsSummaryShownActionEvent` (`summary`) |
| `SignalRunAction` | `RunSignallingActionEvent` (`run`, `data`) | `RunSignalledActionEvent` (`run`, `signal`) |

### Listening to a whole family

Listen to an interface in `RefactorCircus\Keystone\Contracts` to receive every event of that family. Every package of the Refactor Circus suite implements the same interfaces, so one listener hears them all:

| Interface | Receives |
| --- | --- |
| `ModelLifecycleEvent` | every model event |
| `ActionStartingEvent` | every action start |
| `ActionFinishedEvent` | every action finish |

```php
Event::listen(ActionFinishedEvent::class, fn (ActionFinishedEvent $event) => Log::info(class_basename($event)));
```

## Package layout

The code is organised into domain modules under `src/Domains`, each with its own service provider registered by `RefactorCircus\Impex\Domains\DomainServiceProvider`:

| Domain | Holds |
| --- | --- |
| `Run` | Runs, steps and owners; the engine (`Services\Engine` and its collaborators), the replay `Context`, `RunHandle` and `RunQuery`, `impex:tick` |
| `Flow` | The `Flow` and `ResumableAction` base classes, the DSL builders, `FlowRegistry`, flow overrides, `impex:run` |
| `Signal` | Signals and timers, `Waits`, `impex:signal` |
| `Batch` | Batches and their items, `BatchSource`, `BatchChunk`, `BatchRunner` |
| `Channel` | Channels (configured and stored), transports, signing and validation, the endpoint guard, mail recording |
| `Message` | The ledger, inbound receiving, outbound HTTP recording |
| `Subscription` | Streams, subscribers, subscriptions, change detection, fan-out, delivery, the feed |
| `Artifact` | Artifacts and the `PayloadStore` |

Package-wide pieces stay at the top level: `ImpexServiceProvider`, the `Impex` class and facade, `ImpexException`, `Mcp\ImpexServer`, `Support` (locks, job middleware and the base policy), `Contracts\JobMiddlewareFactory`, `Testing\Flows` and `impex:prune`. There is no PHP UI code: the stats, search and settings summary endpoints live in the `Run` domain, and the Atrium front-end module lives in `atrium/` (built to `dist/atrium/`).

Impex stands on [refactor-circus/keystone](https://github.com/Refactor-Circus/Keystone), the shared runtime of the Refactor Circus suite. The event contracts, the model-event trait, the base HTTP and MCP requests, the MCP tool and server bases, the authorizer and the domain service provider base come from it (`RefactorCircus\Keystone\...`), so every package of the suite behaves the same way. Auditing comes from [refactor-circus/keen](https://github.com/Refactor-Circus/Keen), which Impex requires: Keen records Impex's changes and serves its history route and tool where Impex opts in (`Keen::historyRoutes('impex')`, `Keen::historyTools('impex')`), and Impex registers who may read them (`Keen::authorizeHistory('impex', …)`). Cortex 4 offers Impex to its agents on its own. The queued jobs keep their `RefactorCircus\Impex\Jobs` names, because those names are inside job payloads already on a queue.

## Vapor notes

| Constraint | Handling |
|---|---|
| 900s execution ceiling | step-per-invocation; long steps checkpoint and resume |
| 256KB message limit | jobs carry ULIDs only; payloads above 64KB go to the artifact disk |
| 15-minute delay cap | long waits are timer rows swept by `impex:tick` |
| at-least-once delivery | steps are leased before they execute; runs take an idempotency key |
| no local disk | artifacts live on a configured Flysystem disk |
| no shared memory | drives are serialised with a cache lock on a shared, lock-capable store |

## Commands

| | |
|---|---|
| `impex:tick` | fire due timers, reclaim lapsed leases, enforce deadlines, queue subscription detection and due deliveries |
| `impex:run {flow}` | start a run |
| `impex:signal {run} {name}` | deliver a signal to a run |
| `impex:prune` | prune expired runs, messages, subscription events, deliveries and artifacts |

## Roadmap

- [x] Replay engine, rollback, signals, timers, artifact offload, resume
- [x] Flow registry with database overrides
- [x] `fanOut()` and `batch()`
- [x] Messages ledger, inbound channels, outbound recorder
- [x] Run owners and the HTTP API
- [x] MCP server with API parity
- [x] Outbound channels and transports (http, mail, file), signing, mail recording
- [x] Streams, subscriptions, push delivery and the feed
- [x] Dashboard endpoints, `openapi.json` and the TypeScript client; the UI moved to Atrium v2

## Features

Each of these can be turned on and off. With [Laravel Pennant](https://laravel.com/docs/pennant) installed the flag decides, for everyone or for one user, and the config switch is only its starting value: once Pennant has stored a flag, change the flag and not the config. Without Pennant the config switch decides.

| Flag | Config switch in `config/impex.php` | Default | What it covers |
|---|---|---|---|
| `impex.api` | `routes.enabled` | on | The JSON API |
| `impex.channels` | `routes.enabled` | on | The inbound channel endpoints |
| `impex.subscribers` | `routes.enabled` | on | The subscriber API |
| `impex.mcp` | `mcp.web.enabled` | on | The web MCP server |
| `impex.history.api` | `keen.history.routes` | on | The route that lists this package's history, served through Keen |
| `impex.history.mcp` | `keen.history.mcp` | on | The history tool on the MCP server |
| `impex.cortex` | `cortex.enabled` | on | Offering the MCP server and its tools to agents, with Cortex installed. One value for everyone |
| `impex.replay` | `messages.replay.enabled` | on | Replaying failed messages |
| `impex.keen` | `audit.enabled` | on | Keen recording this package's changes, and serving their history. One value for everyone |
| `impex.spotlight` | `spotlight.enabled` | on | Tracking this package's events with Spotlight, when it is installed |

`Feature::for(null)->activate('impex.api')` sets a flag for everyone, and `Feature::for($user)->activate(...)` for one user. Pennant's own `database` store keeps what it has already given each user, so there also call `Feature::activateForEveryone('impex.api')`. With Pennant every route is registered and answers 404 while its flag is off. A flag says whether a feature exists; permissions still decide who may use it. `impex.channels` and `impex.subscribers` have one value for everyone, because their callers are not signed-in users, and are checked before any other middleware. Turning `impex.api` off leaves them on: turn off each one you want closed.

## Failed actions and analytics

Every action that fires an event when it starts and when it finishes also fires one when it fails: `...FailedActionEvent`, named after the starting event. It carries the exception first, then what the starting event carried, and the exception still reaches the caller. Failed events fire at once, not after a commit, since the action's own work was rolled back.

```php
use RefactorCircus\Impex\Domains\Channel\Events\ChannelCreatingFailedActionEvent;

Event::listen(function (ChannelCreatingFailedActionEvent $event): void {
    report_to_ops($event->exception);
});
```

An exception often cannot be serialized, so in a queued listener copy what you need from it first. Listen for every failure in the suite with `RefactorCircus\Keystone\Contracts\ActionFailedEvent`.

With `keen.failures` on, [Keen](https://github.com/Refactor-Circus/Keen) records failed actions in the audit log too, without the message or the input.

With [Spotlight](https://github.com/Refactor-Circus/Spotlight) installed, the events named in `impex.spotlight.events` are tracked for signed-in users. Set `IMPEX_SPOTLIGHT_ENABLED=false`, or turn off the `impex.spotlight` flag, to stop. Impex does not require Spotlight.

## Testing

```bash
composer test
```

`composer test` runs static analysis, the format check, type coverage and the Pest suite, which includes the `openapi.json` staleness check and needs no Node. Regenerate the OpenAPI document and the client with `composer client:generate`, and type-check the client with `npm --prefix client run typecheck`.

## License

MIT. See [LICENSE.md](LICENSE.md).
