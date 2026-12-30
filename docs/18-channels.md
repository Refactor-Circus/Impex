# Channels and transports

A channel is a named boundary: a way in, or a way out. Everything the
application receives or sends goes through one, and every crossing is a row in
the [ledger](07-ledger.md) under the channel's name. That is what makes Impex
the application's I/O gateway rather than a log you remember to write to.

**Every channel carries JSON only**, whatever its transport. An inbound
request whose content type is not `application/json`, `application/*+json` or
`application/x-ndjson` is a `415`, and one whose body does not parse as its
type a `422`; an outbound payload that is not valid JSON throws
`NonJsonPayloadException` before anything is recorded or sent, a streamed one
included ([Streaming](#streaming)). A mail channel is no exception: it sends a JSON payload, which its
[mail handler](#mail-handlers) turns into the mail. There is no setting to turn
this off.

## Where channels come from

Two sources, one catalogue:

- **Configured** in `impex.channels`. Code is the source of truth for the
  channels the application itself owns.
- **Stored** in `impex_channels` (`ChannelModel`), created at runtime through
  the [API](09-api.md#channels), MCP or a subscription — a subscriber's webhook
  endpoint, an integration an operator adds.

A stored channel of the same name **wins** over a configured one. The API
refuses to create a stored channel under a configured name, though, because it
would silently shadow it; to change a configured channel, change the config.

```php
Impex::channels()->all();          // configured and stored, by name
Impex::channels()->configured();   // config only
Impex::channels()->inbound();      // or outbound()
Impex::channels()->get('carrier-api');   // throws UnknownChannelException
Impex::channels()->find('carrier-api');  // or null
```

### Caching

Stored channels are read from the database at most once per
`impex.channel_registry.cache_seconds` (30) in each process. A worker sending a
million deliveries resolves the same few channels over and over; reading them
once per window keeps that off the database. A change made in a process shows
there at once (the registry is flushed whenever a channel is saved or deleted),
and in other processes once their copy ages out.

The route file reads configured channels only, so registering routes never
touches the database. Stored inbound channels are served by the generic
`POST impex/channels/{channel}` endpoint.

## Channel keys

| Key | Default | Meaning |
|---|---|---|
| `direction` | `inbound` | `inbound` or `outbound`. Fixed once traffic has crossed it. |
| `transport` | `http` | `http`, `mail`, `file`, or a name registered with `Impex::transports()->extend()`. |
| `status` | `active` | `active` or `disabled`. A disabled channel neither sends nor receives. |
| `body_policy` | `all` | Which bodies the ledger keeps: `all`, `failures` or `none`. |
| `options` | `[]` | Transport settings — a URL, a mailer, a disk. See below. |
| `credentials` | `[]` | Secrets: `signing_secret`, and older `secrets` still accepted. Encrypted at rest when stored; never returned. |
| `signing_secret` | `null` | Shorthand for `credentials.signing_secret` in config. |
| `signature_header` | `X-Signature` | Header the HMAC validator and signer use. |
| `signature_validator` | `HmacSha256Validator` | Inbound: how a request proves its sender. |
| `profile` | `ProcessEverything` | Inbound: which requests start a run. |
| `flow` | `null` | The flow a message starts. Without one an inbound message starts nothing, and an outbound one the built-in send. |
| `flow_handler` | `null` | A `ChannelHandler` class that picks the flow from the message. See [Flows and handlers](#flows-and-handlers). |
| `retry` | `null` | Outbound: `tries` and `backoff`. Falls back to `impex.outbound.retry`. See [Retries](#retries). |
| `idempotency_header` | `null` | Inbound: header carrying the sender's dedupe key. |
| `store_headers` | `[]` | Headers kept in the ledger. `['*']` keeps everything, deliberately. |
| `queue` | `null` | The queue the runs its messages start go on, both directions. Configured only. |
| `path` | `null` | Inbound, configured only: a custom path, default `channels/{name}`. |

A stored channel keeps the rest of its settings (`flow`, `flow_handler`,
`retry`, `store_headers`, and inbound `signature_header`,
`signature_validator`, `profile`, `idempotency_header`) inside `options`, and its secrets in `credentials`.

## Inbound

See [The ledger](07-ledger.md#inbound-channels). An outbound or disabled
channel answers `404` on the receive endpoint, saying no more about itself
than a name nobody configured.

A request is checked in this order, and recorded in the ledger whatever the
answer: a bad signature is a `403`; a content type other than
`application/json`, `application/*+json` or `application/x-ndjson`
(parameters such as `charset` allowed) is a `415`; a body that does not parse
as its type (an empty one, or an NDJSON line that is not a JSON value,
included) is a `422`. A `415` or `422` is recorded as failed, with its error,
starts no flow, and keeps no idempotency key, so the sender's corrected retry
is not taken for a duplicate.

Two validators ship. Both **fail closed**: a channel with no secret accepts
nothing.

| Validator | Scheme |
|---|---|
| `HmacSha256Validator` (default) | Hex HMAC-SHA256 of the raw body in `signature_header`. |
| `StandardWebhooksValidator` | [Standard Webhooks](https://www.standardwebhooks.com): `webhook-id`, `webhook-timestamp`, `webhook-signature`, signed over `{id}.{timestamp}.{body}`. A timestamp outside `options.tolerance_seconds` (300) is refused even with a good signature: it is a replay, or a clock wrong enough that the sender should hear about it. |

```php
'partner-hooks' => [
    'direction' => 'inbound',
    'credentials' => ['signing_secret' => env('PARTNER_SECRET')],
    'signature_validator' => \RefactorCircus\Impex\Domains\Channel\Support\StandardWebhooksValidator::class,
    'options' => ['tolerance_seconds' => 600],
    'flow' => 'partner-event',
],
```

Both accept **any** of the channel's secrets — `signing_secret` and every entry
in `credentials.secrets` — so a sender can rotate without a window in which its
deliveries are refused.

## Flows and handlers

A message on a channel starts a flow, in either direction. Name it with `flow`
when it is always the same one, or name a handler that picks it:

```php
use RefactorCircus\Impex\Domains\Channel\Contracts\ChannelHandler;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;

final class OrderEvents implements ChannelHandler
{
    public function flow(ChannelConfig $channel, MessageModel $message, array $payload): ?string
    {
        return match ($payload['type'] ?? null) {
            'order.placed' => 'import-order',
            'order.cancelled' => 'cancel-order',
            default => null,
        };
    }
}

'partner-orders' => ['direction' => 'inbound', 'flow_handler' => OrderEvents::class, /* … */],
```

`null` falls back to the channel's `flow`; without one an inbound message
starts nothing and an outbound message is simply sent. The handler runs while
the message is being accepted, so it only picks: the work belongs in the flow.
A class that is not a `ChannelHandler` is refused. `$payload` is empty for a
message sent as a stream.

The flow gets the decoded body as its first argument. An outbound channel's
flow sends the message itself, when it is ready to:

```php
final class ShipmentNotice extends Flow
{
    public function handle(array $shipment): array
    {
        $this->action(ReserveSlot::class, $shipment['id'])->undoWith(ReleaseSlot::class, $shipment['id'])->run();

        return $this->deliver()->run();   // through the channel's transport, with its retries
    }
}
```

`$this->deliver()` is an ordinary step, so `tries()`, `backoff()` and
`continueOnFailure()` apply. `$this->messageId()` is the ledger row that
started the run.

To wrap the send itself, in the process that makes it, pass `deliver()` an
action of your own that calls `DeliverMessage`:

```php
final class DeliverQuietly
{
    public function __construct(private readonly DeliverMessage $deliver, private readonly Tracking $tracking) {}

    public function execute(string $messageId): array
    {
        return $this->tracking->paused(fn (): array => $this->deliver->execute($messageId));
    }
}

$this->deliver(DeliverQuietly::class)->run();
```

A flow's arguments are kept with its run, outside the channel's body policy.
A flow whose `handle()` takes no argument is not given the payload, so its run
keeps no copy; use that where a body may hold personal data.

#### Sending with a client of your own

A flow need not use the channel's transport. One that sends with its own
action, say through a vendor's SDK or a Saloon client, never calls
`deliver()`, and tells Impex what came of it with `Impex::report()`:

```php
final class CreateSalesOrder
{
    public function __construct(private readonly ErpConnector $erp, private readonly Impex $impex) {}

    public function execute(string $messageId, array $order): string
    {
        $response = $this->erp->send(new CreateOrderRequest($order));

        if ($response->failed()) {
            $this->impex->report($messageId, TransportResult::failed('The ERP refused the order.', $response->status(), $response->body()));

            throw new RuntimeException('The ERP refused the order.');   // the step is retried
        }

        $this->impex->report($messageId, TransportResult::sent($response->status(), $response->body()));

        return $response->json('number');
    }
}

final class SalesOrderFlow extends Flow
{
    public function handle(array $order): string
    {
        return $this->action(CreateSalesOrder::class, $this->messageId(), $order)->tries(5)->backoff([60, 300])->run();
    }
}
```

Report from the action, not from `handle()`, which replays. `report()` writes
`sent_at`, `status_code`, `response_preview`, `error` and the rest as a
transport's result does; the latest attempt shows, except that a message that
got across stays sent. It does not retry: the step's own `tries()` and
`backoff()` do, not the channel's `retry`.

**A flow that neither delivers nor reports leaves the message looking unsent**:
its run completes, `failed()` is false and `sent_at` stays null. Nothing sends
it again; `impex:tick` only starts runs that never started. A run that fails
does mark its message failed, with the run's error, but without the status or
the answer unless they were reported.

The channel still names a registered transport, which supplies the message's
`endpoint` in the ledger; `TransportResult`'s `endpoint:` and `method:` say
where it really went.

## Outbound

```php
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;

$receipt = Impex::send('carrier-api', ['zip' => '90210']);            // an array is encoded
$receipt = Impex::send('carrier-api', $json);                          // a string must be JSON
$receipt = Impex::send('ops-mail', ['sku' => $sku, 'left' => 3]);      // built by the mail handler
$receipt = Impex::send('partner-drop', new OutboundMessage(body: $json, id: 'catalogue'));
$receipt = Impex::send('partner-drop', new OutboundMessage(stream: $handle, headers: ['Content-Type' => 'application/x-ndjson']));
```

Outbound works as inbound does: the message is recorded first, then the work
is queued. `Impex::send()` checks the channel and the payload, writes the
ledger row, queues a run and returns. There is no call that sends while you
wait: Impex is for background work, so a lookup a request needs the answer to
is not a channel send.

The `Receipt` means **accepted, never delivered**:

| Property | Meaning |
|---|---|
| `messageId` | The ledger row. |
| `runId` | The run that sends it: the channel's flow, or the built-in `impex:send`. |

How it went is on the message once it has been tried: `sent_at` when it got
across, `status_code`, `duration_ms`, `response_preview`, and `error` for the
last attempt that failed. `$message->failed()` is true once its run has given
up, not while it is still retrying.

What throws at once is a send that could never work: an inbound, disabled or
unknown channel, an unknown transport, a missing required option
(`ChannelUnavailableException`, a `409` over HTTP), a payload that is not JSON
(`NonJsonPayloadException`), or a loop (`ChannelLoopException`). Nothing is
recorded then.

- **Inside a transaction** the run starts when the transaction commits. If it
  rolls back, there is no message and nothing is sent.
- **Inside a flow** send from an action, not from `handle()`, which replays.
  The run and step are recorded as the cause (`run_id`, `step_id`) without
  passing `links`. The run it starts is `started_run_id`. A step that is
  retried sends again, so give the message an `idempotencyKey`.
- **The same `idempotencyKey`** on a channel is one message and one run,
  however often it is sent: the second receipt names the first message.
- **The body is kept until the work is over**, whatever the channel's body
  policy, because the queued run reads it from the ledger. Headers the channel
  does not store are kept encrypted for as long. Then the
  [body policy](#body-policy) applies.
- **Delivery is at least once.** A worker that dies after the other side
  answered sends again, under the same `webhook-id`, so a receiver can drop
  the repeat.

### Retries

A failed attempt is tried again after a wait:

```php
'carrier-api' => [
    // …
    'retry' => ['tries' => 3, 'backoff' => [30, 300]],   // seconds after each failed attempt; the last repeats
],
```

The default, `impex.outbound.retry`, is 5 tries, waiting 1 minute, 5 minutes,
15 minutes and an hour. A wait longer than the queue can delay a job
(`impex.timers.max_queue_delay`) is a timer, fired by `impex:tick`.

Anything another attempt could fix is retried: a timeout, a refused
connection, a 5xx, a 429, a 401 or 404 while the other side is being repaired.
What cannot get better is not: a 400, 413, 415 or 422 (the payload was
refused) and a mistake in the channel's own setup.

There is one message row per send. It shows the latest attempt; every
attempt's error is on the run's step, under `error.attempts`. When all tries
are used the run fails, and so does the message. Then either retry the run
(`Impex::retry($run)`, a fresh set of tries for the same message) or
[replay the message](07-ledger.md#replaying-a-message) (a new message and run).

### While a flow is paused

Pausing a flow never loses an outbound message. It is accepted and its run
held as `pending`, without a deadline; within about five minutes of the flow
being resumed `impex:tick` starts it. That holds for the built-in `impex:send`
too, so pausing it stops every plain send at once. (An inbound message for a
paused flow is still answered `503`: its sender retries.)

### Loops

A flow that sends to the channel that started it would start itself again
without end. Such a send is refused with a `ChannelLoopException`, also when
the way back leads through other channels or a parent run. To send the message
the flow was started with, use `$this->deliver()`.

### The message

`OutboundMessage` carries what to send; the channel supplies where and how.
Anything set on the message wins over the channel's options, so one channel can
serve several paths of the same upstream.

| Field | Meaning |
|---|---|
| `body` | The JSON payload, exactly as sent. Anything else is refused. With `Content-Type: application/x-ndjson`, NDJSON. |
| `stream` | A resource or PSR-7 stream, for a payload too large to hold: one JSON document, or NDJSON with `Content-Type: application/x-ndjson`. Read and checked when it is accepted. See [Streaming](#streaming). |
| `headers` | Added to the channel's `options.headers`. Without a `Content-Type`, `application/json` is sent. |
| `endpoint` | A URL, a path on the disk, or mail recipients. |
| `method` | HTTP method. |
| `id` | The message id; for HTTP it is the `webhook-id` the signer uses. |
| `idempotencyKey` | One message and one run per key and channel. |
| `links` | `run_id`, `step_id`, `delivery_id`: what caused it. Filled in inside a flow. |
| `builder` | A `MessageBuilder` class that builds what is sent. See below. |

`OutboundMessage::json($data, headers:, endpoint:, method:, id:, idempotencyKey:, links:)`
encodes a JSON body and sets `Content-Type`.

#### Building the payload when it is sent

A message waits in the ledger until it is sent, its body with it, and a retry
or a replay sends that same body. When the data may be deleted meanwhile, or
must not be stored a second time (personal data, usually), send a reference and
name a `MessageBuilder`:

```php
use RefactorCircus\Impex\Domains\Channel\Contracts\MessageBuilder;

final class CustomerMessage implements MessageBuilder
{
    public function build(ChannelConfig $channel, OutboundMessage $reference): ?OutboundMessage
    {
        $customer = Customer::find(json_decode((string) $reference->body, true)['id']);

        return $customer === null ? null : OutboundMessage::json($customer->toArray());
    }
}

Impex::send('crm', new OutboundMessage(body: json_encode(['id' => $id]), builder: CustomerMessage::class));
```

The ledger, the runs and a flow's payload hold only the reference. Each attempt,
a retry or a replay included, builds the payload again. `null` completes the
message with nothing sent (`sent_at` is set, `status_code` is not). An exception
from the builder is a failed attempt and its text is recorded, as is whatever
the transport reports, so keep the data out of both. The class name is stored
with the message: keep the class while messages that name it can still be sent.

### Transports

| Transport | Options |
|---|---|
| `http` | `url`, `method` (`POST`), `headers`, `timeout`, `connect_timeout`, `gzip`, `signer`, `guard` |
| `mail` | `handler` (a `MailHandler`; `DefaultMailHandler` when unset), `mailer` (the default mailer when unset), `to` (recipients when the message names none), `subject` (for `DefaultMailHandler`) |
| `file` | `disk` (the default disk when unset), `path`, which may use `{id}`, `{date}` and `{time}`; the file holds the JSON payload, so name it `.json` |

```php
'channels' => [
    'carrier-api' => [
        'direction' => 'outbound',
        'transport' => 'http',
        'options' => ['url' => 'https://api.carrier.test/rates', 'timeout' => 5],
        'credentials' => ['signing_secret' => env('CARRIER_SECRET')],
        'body_policy' => 'failures',
    ],
    'ops-mail' => [
        'direction' => 'outbound',
        'transport' => 'mail',
        'options' => ['to' => 'ops@example.com', 'mailer' => 'ses', 'handler' => LowStockMailHandler::class],
    ],
    'partner-drop' => [
        'direction' => 'outbound',
        'transport' => 'file',
        'options' => ['disk' => 'partner-sftp', 'path' => 'in/catalogue-{date}-{id}.json'],
    ],
],
```

HTTP `timeout` and `connect_timeout` fall back to `impex.outbound.timeout` (10)
and `impex.outbound.connect_timeout` (3). With `gzip` true a body is compressed
and sent with `Content-Encoding: gzip`.

A file channel records the endpoint as `{disk}://{path}`. `{id}` is the same on
every attempt; `{date}` and `{time}` are the attempt's own.

### Streaming

A payload too large to hold in memory, a feed of a million products, say,
goes as `stream`: a resource or a PSR-7 stream. It must still be JSON: one
document (`Content-Type: application/json`, the default), or NDJSON, one JSON
value per line (`Content-Type: application/x-ndjson`). Any other content type
throws `NonJsonPayloadException`.

A stream can be read only once, so `Impex::send()` reads it to its end, spools
it to a temp file (in memory up to 4MB) and stores it before it queues
anything. It is checked on the way, without being held:

- NDJSON is checked line by line, each with `json_validate()`; blank lines are
  skipped and at least one value is required.
- A document goes through a small incremental syntax checker (`Support\JsonStreamValidator`):
  the brackets that are open, what may come next, and the token cut by a
  chunk boundary. It ends only on a complete document.
- Every byte must be UTF-8.

The first invalid byte refuses the send: `NonJsonPayloadException` names the
reason and its byte `offset`, and nothing is recorded. Each attempt then
streams the stored body through the transport. A file channel writes it to a
temporary path beside the target and moves it into place once it is whole, so
a partner never reads half a file. The mail transport reads it whole before
its handler builds the mail.

The body is stored like any other: in the row up to the artifact threshold,
otherwise on the artifact disk, without being held in memory, until the
channel's body policy applies. A streamed message kept that way replays unchanged (its body is sent
whole). An NDJSON body cannot be edited; a JSON document can, within the
editing limits.

### Mail handlers

A mail channel sends a JSON payload like any other channel, and its handler
builds the mail from it: a class implementing `MailHandler`, named in the
channel's `options.handler`. The ledger records the payload, not the MIME
message, so a replay (edited or not) goes back through the handler and is
sent again. With `store_headers`, the mail's `to`, `subject` and `message-id`
are kept as headers; the recipients are in the endpoint (`mailto:`) as
before.

```php
use Illuminate\Contracts\Mail\Mailable;
use RefactorCircus\Impex\Domains\Channel\Contracts\MailHandler;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;

final class LowStockMailHandler implements MailHandler
{
    public function build(array $payload, ChannelConfig $channel): Mailable
    {
        return new LowStockMail(sku: $payload['sku'], left: $payload['left']);
    }
}

// config/impex.php
'ops-mail' => [
    'direction' => 'outbound',
    'transport' => 'mail',
    'options' => ['to' => 'ops@example.com', 'handler' => LowStockMailHandler::class],
    'store_headers' => ['to', 'subject', 'message-id'],
],

Impex::send('ops-mail', ['sku' => 'ABC-1', 'left' => 3]);
```

A channel without a handler uses `DefaultMailHandler`: a subscription
delivery (a payload with `stream` and `events`) becomes its digest mail, and
anything else is mailed as the pretty-printed JSON with the channel's
`subject` (its name when unset). A handler that is not a `MailHandler` is
refused, recorded as a failed send, rather than resolved: a stored channel's
options come from an API caller.

### Custom transports

`TransportManager` is a Laravel `Manager`. Register a transport by name and
point a channel's `transport` at it:

```php
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;

Impex::transports()->extend('sqs', fn ($app) => $app->make(SqsTransport::class));
```

A transport implements two methods. `endpoint()` says where a message is going,
as the ledger shows it, and `send()` sends it once and returns a
`TransportResult`. It does **not** record: Impex writes the message before it
calls the transport and the result after, and decides about retries. See
[Extending](12-extending.md#custom-transports).

## Body policy

Every crossing is recorded with its size and a sha256 of the body. The body
policy decides only whether the **body itself** is kept:

| Policy | Keeps |
|---|---|
| `all` | every body (the default) |
| `failures` | bodies of failed crossings: an error, or a status of 400 or above |
| `none` | no bodies |

For an outbound message the policy applies once its run has finished; until
then the body is needed to send it. The start of the response follows the same
policy. With `none` a message that failed cannot be retried or replayed.

A channel pushing a million product updates a day can keep only the failures,
whose bodies are the ones anybody opens; the sha256 still lets you match a
delivery to what the other side says it received. Traffic on a name no channel
defines — an ad hoc label passed to `Impex::http()` — keeps everything.

## Signing

An HTTP send through a channel that has a secret is signed. The signer is the
channel's `options.signer`, else `impex.outbound.signer`; set the latter to
`null` to sign nothing.

| Signer | Headers |
|---|---|
| `StandardWebhooksSigner` (default) | `webhook-id`, `webhook-timestamp`, `webhook-signature` — `v1,{base64 HMAC-SHA256 of "{id}.{timestamp}.{body}"}`, once per secret, space-separated |
| `HmacSha256Signer` | The hex HMAC-SHA256 of the body under the current secret, in `signature_header` — the mirror of `HmacSha256Validator` |

A `whsec_`-prefixed secret is the Standard Webhooks base64 encoding of the key
and is decoded first; any other secret is used as it is. Signing under the id
and timestamp means a captured delivery cannot be replayed under a new id or
after the receiver's tolerance window. Write your own by implementing
`RefactorCircus\Impex\Domains\Channel\Contracts\Signer`.

### Rotating a secret

```
POST impex/channels/{channel}/rotate-secret
```

`RotateChannelSecretAction` gives a **stored** channel a new `whsec_` secret
and keeps the previous one in `credentials.secrets`. The new secret is in the
response once and never again. Outbound, every secret signs, so a receiver
verifying with either keeps accepting deliveries while it switches. Inbound,
either verifies. The next rotation drops the oldest. A configured channel
rotates in config: put the old secret in `credentials.secrets` and the new one
in `signing_secret`.

## The endpoint guard

A subscriber registers a URL and the application calls it. Without a guard, a
URL resolving to `169.254.169.254` or `10.0.0.5` turns every delivery into a
request from inside your network (SSRF). `EndpointGuard`:

1. requires `https` (plain `http` only with `impex.outbound.allow_insecure`),
2. resolves the host once and refuses any private or reserved address,
3. pins the request to the address that passed (`CURLOPT_RESOLVE`), so a DNS
   answer that changes between the check and the call cannot slip past it.

It applies to HTTP sends through a channel **someone outside the application
supplied** — one with an owner, such as a subscription's endpoint — and to any
channel whose `options.guard` is `true`. An owned channel's URL is also checked
when it is created or changed, so a bad URL is refused (`422`) to the person
entering it rather than discovered at the first delivery. With
`impex.authorization.enabled` on, a channel created through the API or MCP belongs to
the user who created it, so it is guarded too.

A guarded send to an unsafe endpoint is a failed attempt, recorded and retried
like any other send that could not go out. Leave `impex.outbound.guard`
on outside tests; a test suite talking to `Http::fake()` hosts turns it off.

## Mail

Impex sends and records mail only through `mail` channels: a JSON payload and
the channel's [mail handler](#mail-handlers). Mail the application sends
itself (Mailables, notifications, password resets) does not pass through
Impex and is not in the ledger; to keep a mail in the ledger, send it through
a mail channel.

## Managing stored channels

Over HTTP (see [HTTP API](09-api.md#channels)), MCP
(`create-channel-tool`, `update-channel-tool`, `delete-channel-tool`,
`rotate-channel-secret-tool`), or the dashboard's Channels screen to read them.

```json
POST impex/channels
{
  "name": "warehouse-api",
  "direction": "outbound",
  "transport": "http",
  "body_policy": "failures",
  "options": { "url": "https://wms.example.com/events" },
  "credentials": { "signing_secret": "whsec_…" }
}
```

- A name is lowercase letters, digits, `.`, `_` and `-`. It is on every ledger
  row, so it never changes; nor does the direction.
- `options.flow_handler` must be a `ChannelHandler`, and `options.retry` holds
  `tries` (1 to 100) and `backoff` (seconds, one or a list).
- Updating `options` or `credentials` replaces the whole value.
- Deleting a channel leaves its traffic in the ledger: rows carry the name, not
  a key.
- With `impex.authorization.enabled` on, a stored channel's owner may read, change or
  delete it; anyone else needs `impex.channels.view`, `.update` or `.delete`,
  which also cover the application's channels (those with no owner). Creating
  one needs `impex.channels.create`.
