# The ledger

Every payload that crosses the application boundary becomes a row in
`impex_messages`, in both directions: one row per crossing, with its channel,
endpoint, status, duration, size and a sha256 of the body, linked to the run,
step or subscription delivery that caused it. A crossing that failed is
recorded too — a timeout or a refused connection is exactly the one someone
opens the ledger to find.

Channels, transports and `Impex::send()` are covered in
[Channels and transports](18-channels.md). This page is about what gets
recorded, and receiving.

## How a row is written

`MessageRecorder` writes each row with a single query-builder insert, not
through Eloquent. This is the hottest table in an application that sends a
million deliveries a day, so no `MessageModel` lifecycle events fire per row;
only `MessageRecorded` does, carrying the new row's id.

An outbound channel message is recorded **before** it is sent, and each attempt
writes its result on that same row: `status_code`, `duration_ms`, `error`,
`response_preview`, and `sent_at` once it got across.

A message names up to two runs. `run_id` is the run that **caused** it (a flow
that sent it); `started_run_id` is the run it **started** (a webhook's flow, or
the run that sends an outbound message).

### Bodies

| Body | Where it goes |
|---|---|
| Up to `impex.artifacts.inline_threshold` | Whole, in the row's `body` column |
| Larger | The artifact disk, referenced by `body_artifact_id`, so a 40MB supplier feed does not land in a column |
| Binary (not valid UTF-8) | Base64'd first, with `body_encoding: base64` — a text column and the artifact's JSON envelope both need valid UTF-8 |
| A channel send's `stream` | Spooled and stored when it is accepted, like any body (in the row or as an artifact) without being held in memory; the body policy applies once it was sent, and its size and sha256 are always kept |
| An `Impex::http()` request body above `impex.messages.max_recorded_bytes` or that cannot be rewound | Not kept: recorded by size alone, so recording never holds a whole feed in memory |

`body_preview` keeps the first `impex.messages.preview_bytes` of a text body
for list views. `body_sha256` and `bytes` are kept **whatever happens to the
body**, so a delivery can be matched to what the other side says it received.

```php
Impex::body($message);       // the full body, from the column or the disk, decoded
$message->body_preview;      // the first 2KB, for a list view
```

`Impex::body()` answers `null` when the body was not kept. The raw `body`
column is hidden from serialization; read it through `Impex::body()`, which
decodes base64.

### Body policy

Whether a body is kept at all is the channel's `body_policy`: `all` (the
default), `failures` (an error, or a status of 400 or above) or `none`. A
channel pushing a million product updates a day can keep only the failures,
whose bodies are the ones anybody opens. Traffic on a name no channel defines
keeps everything. See [Channels](18-channels.md#body-policy).

### Headers

Only the headers a channel names in `store_headers` are stored. Webhook headers
routinely carry bearer tokens and signatures, and the dashboard renders this
table. Use `['*']` to store everything, deliberately.

## Inbound: channels

An inbound channel is a named way in.

```php
// config/impex.php
'channels' => [
    'supplier-feed' => [
        'direction' => 'inbound',
        'signing_secret' => env('IMPEX_SUPPLIER_SECRET'),
        'signature_header' => 'X-Signature',
        'signature_validator' => \RefactorCircus\Impex\Domains\Channel\Support\HmacSha256Validator::class,
        'profile' => \RefactorCircus\Impex\Domains\Channel\Support\ProcessEverything::class,
        'idempotency_header' => 'X-Request-Id',
        'flow' => 'extract-products',
        'store_headers' => ['content-type', 'x-request-id'],
        'path' => null,   // defaults to channels/supplier-feed
    ],
],
```

`POST /impex/channels/supplier-feed` then:

1. validates the signature,
2. records the request in the ledger,
3. applies the profile,
4. responds `202` immediately,
5. queues the bound flow with the decoded JSON body as its first argument.

```json
{ "message": "Accepted.", "message_id": "01JQ…", "run_id": "01JQ…" }
```

A channel can name a `flow_handler` instead of a `flow`, which picks the flow
from the message ([Flows and handlers](18-channels.md#flows-and-handlers)). One
that starts nothing answers `202` with only `message_id`. Channels stored
at runtime receive on the same generic endpoint. An outbound or disabled
channel answers `404`.

### A rejected request is still recorded

A bad signature returns `403` and starts no run — but the message row is written
first, with `signature_valid: false`. It is evidence of what an upstream sent,
which is exactly what a ledger is for.

### Idempotency

`unique(channel, idempotency_key)` — a plain index cannot dedupe concurrent
redelivery, because both requests pass the `SELECT` and both insert. Scoped to
the channel because two suppliers may legitimately reuse a key. The recorder
uses `insertOrIgnore` against that index, so of two concurrent redeliveries one
writes and the other reads the winner's row back instead of failing.

Set `idempotency_header` and a redelivered webhook returns the original message
and run instead of starting a second one. The run is started under the same key,
and a run's key is unique per flow.

### Signature validation

Two validators ship, `HmacSha256Validator` (the default) and
`StandardWebhooksValidator`, and both accept any of the channel's secrets so a
sender can rotate without a gap. See
[Channels](18-channels.md#inbound). Every other upstream signs differently:

```php
namespace App\Impex;

use Illuminate\Http\Request;
use RefactorCircus\Impex\Domains\Channel\Contracts\SignatureValidator;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;

final class StripeSignatureValidator implements SignatureValidator
{
    public function isValid(Request $request, ChannelConfig $config): bool
    {
        $header = (string) $request->header($config->signatureHeader);

        [$timestamp, $signature] = $this->parse($header);

        foreach ($config->secrets() as $secret) {
            $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

            // Constant-time: a timing-variable comparison leaks the signature
            // one byte at a time.
            if (hash_equals($expected, $signature)) {
                return abs(time() - (int) $timestamp) < 300;
            }
        }

        return false;
    }
}
```

```php
'signature_validator' => \App\Impex\StripeSignatureValidator::class,
```

Fail closed: a channel with no secret should accept nothing.

### Filtering with a profile

```php
namespace App\Impex;

use Illuminate\Http\Request;
use RefactorCircus\Impex\Domains\Channel\Contracts\ChannelProfile;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;

final class OnlyProductEvents implements ChannelProfile
{
    public function shouldProcess(Request $request, ChannelConfig $config): bool
    {
        return str_starts_with((string) $request->json('type'), 'product.');
    }
}
```

A request the profile rejects is still recorded and still answered `202`
(`Accepted, not processed.`). It simply starts no run.

## Outbound

A send through an outbound channel is recorded, then queued. The receipt names
the message and the run that sends it:

```php
$receipt = Impex::send('carrier-api', ['skus' => $skus]);

MessageModel::find($receipt->messageId)->sent_at;   // null until it got across
```

See [Channels](18-channels.md#outbound). Two lower-level tools remain for
traffic that does not go through a channel. Neither is a channel send: they
record traffic as it went over the wire, in whatever format it was (form
posts, XML, CSV, an empty GET), and the JSON-only rule does not apply to
them. A message they recorded can be replayed (and edited) only when its body
is JSON and it was recorded on a channel that is still configured and faces
the same way, the same rules as for any other message; anything else stays
evidence only.

`Impex::http()` returns a `PendingRequest` with a recorder middleware attached,
so every call inside an action lands in the ledger with its run and step,
timing, and the request headers the channel names in `store_headers`. A call
that never got a response — a timeout, a refused connection — is recorded with
its error too.

```php
final class FetchPricing
{
    public function __construct(private readonly Impex $impex) {}

    public function execute(array $skus, string $runId): array
    {
        return $this->impex->http('vendor-api', $runId)
            ->post('https://vendor.test/quote', ['skus' => $skus])
            ->json();
    }
}
```

For egress neither can see — a message published to another system by its own
client:

```php
Impex::record(
    channel: 'sftp-drop',
    endpoint: 'sftp://partner.test/in/catalogue.csv',
    body: $csv,
    transport: 'file',
    runId: $runId,
);
```

Mail is recorded only when it is sent through a `mail` channel, from a JSON
payload and the channel's mail handler. See
[Channels](18-channels.md#mail-handlers).

## Reading the ledger

```php
use RefactorCircus\Impex\Domains\Message\Enums\Direction;

MessageModel::query()->where('direction', Direction::Inbound)->latest('occurred_at')->get();
MessageModel::query()->where('delivery_id', $deliveryId)->first();   // what a subscription delivery sent

$run->messages;                       // everything this run caused
MessageModel::query()->where('started_run_id', $run->id)->first();   // what started it
```

```
GET impex/messages?direction=inbound&channel=supplier-feed
GET impex/messages/{message}
GET impex/messages/{message}/body
GET impex/messages?replayed_from={message}
```

## Replaying a message

A failed crossing can be sent again, unchanged or with its body edited, from
the API, MCP (`replay-message-tool`) or the Atrium message page:

```
POST impex/messages/{message}/replay            # unchanged
POST impex/messages/{message}/replay  {"body": "{\"sku\":\"ABC-2\"}"}
```

A replay takes the path the original took. Inbound, the body is recorded on
its channel and handed to the channel's flow exactly as a webhook is (the
channel's profile is asked, the flow starts on the channel's queue), which
starts a new run; the signature is not checked again, since an operator, not
the upstream, sent it. Outbound, it is recorded and queued like any
send: a new run takes it to the endpoint the original went to, with the
channel's headers, signing, endpoint guard and retries, and with a fresh message
id, so a receiver that dedupes by `webhook-id` does not drop it. The answer
means queued: the new message says how it went. (Retrying the original's run
instead, with `Impex::retry()`, sends the same message again under its own id.)

The ledger is write-once: the original never changes. The replay is a new
message whose `replayed_from_id` names the original, with `replayed_by_type`
and `replayed_by_id` (who replayed it) and `body_edited`. It carries no
idempotency key, so it is never folded into the original. Keen's audit entry
for it (while `impex.audit.enabled` is on) is about the original and records
the replay's id and a summary of the edit (lines added and removed, sizes,
sha256s), never the body.

Only failed messages can be replayed with `impex.messages.replay`: an error,
an answer of 400 or more, a signature that did not check out, or a message
whose run failed. A message whose run is still going, retrying included, has not
failed yet. `impex.messages.replay-any` replays any message.

A replay is refused with a `422` when:

- the body was not kept (the channel's body policy) or the artifact that held
  it is gone;
- the channel is no longer configured, faces the other way, is disabled, or
  (inbound) starts no flow;
- an outbound original is still being sent: wait for its run, or cancel it;
- the body is not JSON, edited or not: channels carry JSON only, so a body
  recorded before v2.1.0 (a CSV drop, a MIME mail) or through
  `Impex::http()` or `Impex::record()` in another format has no way back
  out (a binary body is not JSON either);
- the edited body is over `impex.messages.replay.editable_max_bytes` (1 MiB by
  default) or is not valid JSON;
- `impex.messages.replay.enabled` is off.

`GET impex/messages/{message}/body` loads the body for an editor: `body` is set
when it can be edited, otherwise `reason` is `not_kept`, `artifact_missing`,
`binary`, `not_json` or `too_large`. A body over the editable limit can still be replayed
unchanged.

### Editing in Atrium

The Atrium message page's Edit and retry edits a JSON body in a form; there is
no raw text to edit. A body with more than 5,000 values is not offered for
editing (the page says why) and can still be retried unchanged; a body that is
not JSON is offered neither, since channels carry JSON only.

- A string, number, boolean or null is a field of its own type, and stays
  that type when saved (a number field must hold a number; null is shown, not
  edited).
- A nested object is a labelled section that folds away.
- An array of objects is a table: a column for every key any row has, an
  editable cell per value, and buttons to delete a row, add one (blank, with
  every column, each blank of the column's type) and move one up or down. A
  cell holding an object or array is not flattened: its button opens that
  value in its own editor below the table.
- Any other array is a list to add to, remove from and reorder.

The form writes the body back in its own layout: key order, pretty or compact
with the original indent and line endings, a number's own text (`12.50` stays
`12.50`) and a string's own escapes. An untouched body is sent byte for byte
as it came.

Review lists what changed in plain words: `customer.email changed`,
`lines: row 2 removed`, `lines row 1 qty: 2 → 3`, `lines: rows reordered`.
Numbers, booleans and nulls show their old and new values; strings only say
they changed, so a summary never repeats personal data. A row is matched by
its content, so deleting row 2 reads as that rather than as every later row
changing. Sending posts the edited JSON to
`POST impex/messages/{message}/replay`, which checks it again.

## Retention

```php
'retention' => [
    'messages_days' => 90,
    'artifacts_days' => 365,   // never shorter than what points at it
],
```

Artifacts must never expire before the rows referencing them, or a failed run
loses the payloads you would open it to read. `impex:prune` deletes in
dependency order.
