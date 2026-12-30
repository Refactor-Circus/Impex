# Channels and transports

A channel is a named boundary: a way in, or a way out. Everything the
application receives or sends goes through one, and every crossing is a row in
the [ledger](07-ledger.md) under the channel's name. That is what makes Impex
the application's I/O gateway rather than a log you remember to write to.

**Every channel carries JSON only**, whatever its transport. An inbound
request whose content type is not `application/json`, `application/*+json` or
`application/x-ndjson` is a `415`, and one whose body does not parse as its
type a `422`; an outbound payload that is not valid JSON throws
`NonJsonPayloadException` before anything leaves, and a streamed one is
checked as it is written ([Streaming](#streaming)). A mail channel is no exception: it sends a JSON payload, which its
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
| `signature_header` | `X-Signature` | Header the HMAC validator and signer use, and the one `SharedSecretValidator` reads the secret from. |
| `signature_validator` | `HmacSha256Validator` | Inbound: how a request proves its sender. |
| `profile` | `ProcessEverything` | Inbound: which requests start a run. |
| `flow` | `null` | Inbound: the flow a request starts. |
| `idempotency_header` | `null` | Inbound: header carrying the sender's dedupe key. A key over 191 characters is stored as `sha256:` and its hash. |
| `store_headers` | `[]` | Headers kept in the ledger. `['*']` keeps everything, deliberately. |
| `queue` | `null` | Reserved; not read by the engine. |
| `path` | `null` | Inbound, configured only: a custom path, default `channels/{name}`. |

A stored channel keeps its inbound settings (`signature_header`,
`signature_validator`, `profile`, `flow`, `store_headers`,
`idempotency_header`) inside `options`, and its secrets in `credentials`.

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

Three validators ship. All **fail closed**: a channel with no secret accepts
nothing.

| Validator | Scheme |
|---|---|
| `HmacSha256Validator` (default) | Hex HMAC-SHA256 of the raw body in `signature_header`. |
| `StandardWebhooksValidator` | [Standard Webhooks](https://www.standardwebhooks.com): `webhook-id`, `webhook-timestamp`, `webhook-signature`, signed over `{id}.{timestamp}.{body}`. A timestamp outside `options.tolerance_seconds` (300) is refused even with a good signature: it is a replay, or a clock wrong enough that the sender should hear about it. |
| `SharedSecretValidator` | The secret itself in `signature_header`, for a sender that cannot sign. It proves the sender, not that the body arrived unchanged, so use it only over HTTPS and only when neither of the others is possible. That header is never kept in the ledger, whatever `store_headers` says. |

```php
'partner-hooks' => [
    'direction' => 'inbound',
    'credentials' => ['signing_secret' => env('PARTNER_SECRET')],
    'signature_validator' => \RefactorCircus\Impex\Domains\Channel\Support\StandardWebhooksValidator::class,
    'options' => ['tolerance_seconds' => 600],
    'flow' => 'partner-event',
],
```

All accept **any** of the channel's secrets — `signing_secret` and every entry
in `credentials.secrets` — so a sender can rotate without a window in which its
deliveries are refused.

## Outbound

```php
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;

$receipt = Impex::send('carrier-api', ['zip' => '90210']);            // an array is encoded
$receipt = Impex::send('carrier-api', $json);                          // a string must be JSON
$receipt = Impex::send('ops-mail', ['sku' => $sku, 'left' => 3]);      // built by the mail handler
$receipt = Impex::send('partner-drop', new OutboundMessage(body: $json, id: 'catalogue'));
$receipt = Impex::send('partner-drop', new OutboundMessage(stream: $handle, headers: ['Content-Type' => 'application/x-ndjson']));
```

`Impex::send()` resolves the channel, picks its transport, sends, and records
the crossing. It returns a `Receipt`:

| Property | Meaning |
|---|---|
| `successful` | Whether the other side took it: a 2xx, a mail handed over, a file written. `failed()` is the inverse. |
| `messageId` | The ledger row that records it. |
| `statusCode` | HTTP only. |
| `durationMs` | |
| `error` | `{message, class}` or `{message, response}`, when it failed. |
| `response` | HTTP only: the first `impex.messages.preview_bytes` of the response body. |

**A failed send is a failed receipt, not an exception.** A 500, a timeout, a
refused connection and a refused endpoint are all recorded and returned, so the
caller decides what a failure means — a subscription delivery backs off, a flow
action might throw to retry. What does throw is a channel that cannot send at
all: an inbound one, a disabled one, an unknown transport, or a missing
required option (`ChannelUnavailableException`, a `409` over HTTP), and a
payload that is not valid JSON (`NonJsonPayloadException`).

### The message

`OutboundMessage` carries what to send; the channel supplies where and how.
Anything set on the message wins over the channel's options, so one channel can
serve several paths of the same upstream.

| Field | Meaning |
|---|---|
| `body` | The JSON payload, exactly as sent. Anything else is refused. With `Content-Type: application/x-ndjson`, NDJSON. |
| `stream` | A resource or PSR-7 stream, for a payload too large to hold: one JSON document, or NDJSON with `Content-Type: application/x-ndjson`. Checked as it is written. See [Streaming](#streaming). |
| `headers` | Added to the channel's `options.headers`. Without a `Content-Type`, `application/json` is sent. |
| `endpoint` | A URL, a path on the disk, or mail recipients. |
| `method` | HTTP method. |
| `id` | The message id; for HTTP it is the `webhook-id` the signer uses. |
| `idempotencyKey` | |
| `links` | `run_id`, `step_id`, `delivery_id`: what the ledger row is linked to. |

`OutboundMessage::json($data, headers:, endpoint:, method:, id:, idempotencyKey:, links:)`
encodes a JSON body and sets `Content-Type`. Pass `links: ['run_id' => $runId, 'step_id' => $stepId]` from
an action so the row is traceable to the work that made it.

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

A file channel records the endpoint as `{disk}://{path}`.

### Streaming

A payload too large to hold in memory, a feed of a million products, say,
goes as `stream`: a resource or a PSR-7 stream. It must still be JSON: one
document (`Content-Type: application/json`, the default), or NDJSON, one JSON
value per line (`Content-Type: application/x-ndjson`). Any other content type
throws `NonJsonPayloadException` before anything is sent.

The stream is checked as the transport reads it, without being held:

- NDJSON is checked line by line, each with `json_validate()`; blank lines are
  skipped and at least one value is required.
- A document goes through a small incremental syntax checker (`Support\JsonStreamValidator`):
  the brackets that are open, what may come next, and the token cut by a
  chunk boundary. It ends only on a complete document.
- Every byte must be UTF-8.

The first invalid byte stops the send: the HTTP upload (chunked) is aborted,
and the receipt fails with an error naming the reason and its byte `offset`,
which the ledger records too. A file channel writes the stream to a
temporary path beside the target and moves it into place only once all of it
was JSON, so a partner never reads half a file. The mail transport reads a
stream whole before its handler builds the mail.

As it is read, the stream is hashed and spooled to a temp file (in memory up
to 4MB), so the ledger keeps its size and sha256 as for any body, and keeps
the body itself by the channel's body policy: in the row up to the artifact
threshold, otherwise copied from the spool to the artifact disk without being
held. A streamed message kept that way replays unchanged (its body is sent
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

A transport implements `Transport::send(ChannelConfig $channel, OutboundMessage $message): Receipt`,
and **records its own crossing** through `MessageRecorder::record()`, success or
failure, so the ledger stays the one place to answer "did we send it?". See
[Extending](12-extending.md#custom-transports).

## Body policy

Every crossing is recorded with its size and a sha256 of the body. The body
policy decides only whether the **body itself** is kept:

| Policy | Keeps |
|---|---|
| `all` | every body (the default) |
| `failures` | bodies of failed crossings: an error, or a status of 400 or above |
| `none` | no bodies |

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

A guarded send to an unsafe endpoint is recorded and returned as a failed
receipt, like any other send that could not go out. Leave `impex.outbound.guard`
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
- Updating `options` or `credentials` replaces the whole value.
- Deleting a channel leaves its traffic in the ledger: rows carry the name, not
  a key.
- With `impex.authorization.enabled` on, a stored channel's owner may read, change or
  delete it; anyone else needs `impex.channels.view`, `.update` or `.delete`,
  which also cover the application's channels (those with no owner). Creating
  one needs `impex.channels.create`.
