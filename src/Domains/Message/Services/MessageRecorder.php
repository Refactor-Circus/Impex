<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Domains\Artifact\Enums\ArtifactKind;
use RefactorCircus\Impex\Domains\Artifact\Exceptions\PayloadException;
use RefactorCircus\Impex\Domains\Artifact\Services\PayloadStore;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Enums\BodyPolicy;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Message\Data\StreamedBody;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Events\MessageRecorded;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Support\Tables;

/**
 * Writes the ledger.
 *
 * Every payload that crosses the application boundary becomes a row here,
 * linked to the run, step or delivery that caused it. This is the hot path of
 * everything the application sends and receives, so a row is written with one
 * query-builder insert rather than through Eloquent: no model events fire per
 * row, only MessageRecorded. A message Impex sends is recorded before it
 * goes, so its row is completed by one more plain update per attempt.
 *
 * Bodies up to the artifact threshold are kept whole in the row; larger ones
 * go to the artifact disk, so a 40MB supplier feed does not land in a column.
 * Whether a body is kept at all is the channel's body policy; its size and
 * sha256 are kept regardless.
 */
final class MessageRecorder
{
    public function __construct(
        private readonly PayloadStore $payloads,
        private readonly Config $config,
        private readonly Events $events,
        private readonly ChannelRegistry $channels,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * Record one crossing.
     *
     * @param  array<string, mixed>|null  $headers
     * @param  array<string, mixed>|null  $error
     * @param  BodyPolicy|null  $policy  Null uses the channel's own.
     * @param  int|null  $bytes  The size of a body too large to pass in, such
     *                           as a streamed feed.
     * @param  StreamedBody|null  $streamed  A body sent as a stream: its size
     *                                       and sha256 are recorded, and it is
     *                                       kept (from its spool) as any body.
     * @param  string|null  $id  The row's id, when the caller needs it first.
     * @param  string|null  $envelope  What it takes to send it later, encrypted.
     * @param  string|null  $builder  The class that builds what it sends, when
     *                                the body is only a reference.
     */
    public function record(
        Direction $direction,
        string $channel,
        string $transport,
        string $endpoint,
        ?string $body = null,
        ?string $method = null,
        ?int $statusCode = null,
        ?array $headers = null,
        ?string $runId = null,
        ?string $stepId = null,
        ?bool $signatureValid = null,
        ?int $durationMs = null,
        ?array $error = null,
        ?string $idempotencyKey = null,
        ?BodyPolicy $policy = null,
        ?string $deliveryId = null,
        ?int $bytes = null,
        ?StreamedBody $streamed = null,
        ?string $id = null,
        ?string $envelope = null,
        ?string $builder = null,
    ): MessageModel {
        $body ??= '';
        $size = $bytes ?? ($streamed === null ? strlen($body) : $streamed->bytes);
        $id ??= (new MessageModel)->newUniqueId();
        $now = Carbon::now();
        $failed = $error !== null || ($statusCode !== null && $statusCode >= 400);
        $keep = ($body !== '' || ($streamed !== null && $streamed->bytes > 0)) && ($policy ?? $this->channels->bodyPolicy($channel))->keeps($failed);

        $row = [
            'id' => $id,
            'run_id' => $runId,
            'started_run_id' => null,
            'step_id' => $stepId,
            'delivery_id' => $deliveryId,
            'direction' => $direction->value,
            'channel' => $channel,
            'transport' => $transport,
            'endpoint' => $endpoint,
            'method' => $method,
            'status_code' => $statusCode,
            'headers' => $headers === null ? null : $this->json($headers),
            'body' => null,
            'body_artifact_id' => null,
            'body_preview' => null,
            'body_encoding' => 'utf8',
            'body_sha256' => $streamed === null ? ($body === '' ? null : hash('sha256', $body)) : $streamed->sha256,
            'bytes' => $size,
            'signature_valid' => $signatureValid,
            'duration_ms' => $durationMs,
            'error' => $error === null ? null : $this->json($error),
            'idempotency_key' => $idempotencyKey,
            'replayed_from_id' => null,
            'replayed_by_type' => null,
            'replayed_by_id' => null,
            'body_edited' => false,
            'envelope' => $envelope,
            'builder' => $builder,
            'response_preview' => null,
            'sent_at' => null,
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if ($keep) {
            $row = [...$row, ...($streamed === null ? $this->storeBody($body, $id, $runId) : $this->storeStreamed($streamed, $id, $runId))];
        }

        $query = $this->db->table(Tables::name('messages'));

        // Scoped to the channel, because two suppliers may legitimately reuse
        // a key. insertOrIgnore leans on the unique index, so two concurrent
        // redeliveries cannot both write: the loser reads the winner's row
        // back instead of failing.
        if ($idempotencyKey !== null && $query->insertOrIgnore($row) === 0) {
            $existing = MessageModel::query()
                ->where('channel', $channel)
                ->where('idempotency_key', $idempotencyKey)
                // A locking read: inside a transaction a plain one may not
                // see the row that just won.
                ->sharedLock()
                ->first();

            if ($existing instanceof MessageModel) {
                return $existing;
            }
        } elseif ($idempotencyKey === null) {
            $query->insert($row);
        }

        $this->events->dispatch(new MessageRecorded($id));

        return (new MessageModel)->newFromBuilder($row);
    }

    /**
     * Write what came of an attempt on the message it was made for. The
     * latest attempt is the one that shows.
     *
     * @param  int|null  $durationMs  Null when nobody measured it.
     * @param  array<int, string>  $storeHeaders
     */
    public function finish(MessageModel $message, TransportResult $result, ?int $durationMs, array $storeHeaders): void
    {
        $headers = $result->headers === null ? null : $this->filterHeaders($result->headers, $storeHeaders);

        $columns = [
            'status_code' => $result->statusCode,
            'duration_ms' => $durationMs,
            'error' => $result->error === null ? null : $this->json($result->error),
            'response_preview' => $result->response === null ? null : $this->preview(mb_scrub($result->response, 'UTF-8')),
            'sent_at' => $result->successful ? Carbon::now() : null,
            'updated_at' => Carbon::now(),
            ...($result->endpoint === null ? [] : ['endpoint' => $result->endpoint]),
            ...($result->method === null ? [] : ['method' => $result->method]),
            ...($headers === null ? [] : ['headers' => $this->json($headers)]),
        ];

        $this->update($message, $columns);
    }

    /**
     * Drop a message's body, what was answered to it and its envelope. Its
     * size and sha256 stay.
     */
    public function forgetBody(MessageModel $message): void
    {
        $this->update($message, ['body' => null, 'body_artifact_id' => null, 'body_preview' => null, 'response_preview' => null, 'envelope' => null]);
    }

    /**
     * Drop what was needed only to send the message.
     */
    public function forgetEnvelope(MessageModel $message): void
    {
        if ($message->getRawOriginal('envelope') !== null) {
            $this->update($message, ['envelope' => null]);
        }
    }

    /**
     * A recorded body, or null when the ledger or its artifact is without it.
     */
    public function bodyOrNull(MessageModel $message): ?string
    {
        try {
            return $this->body($message);
        } catch (PayloadException) {
            return null;
        }
    }

    /**
     * A recorded body as a stream, read from its artifact without being held.
     *
     * @return resource|null
     */
    public function stream(MessageModel $message): mixed
    {
        if ($message->body_artifact_id !== null) {
            try {
                return $this->payloads->readStream($message->body_artifact_id);
            } catch (PayloadException) {
                return null;
            }
        }

        $stream = $message->body === null ? false : fopen('php://temp', 'w+b');

        if ($stream === false) {
            return null;
        }

        fwrite($stream, (string) $message->body);
        rewind($stream);

        return $stream;
    }

    /**
     * Read a recorded body back. Null when the channel's policy did not keep it.
     */
    public function body(MessageModel $message): ?string
    {
        $body = $message->body;

        if ($body === null && $message->body_artifact_id !== null) {
            $stored = $this->payloads->get(null, $message->body_artifact_id);
            $body = is_string($stored) ? $stored : null;
        }

        if ($body === null) {
            return null;
        }

        if ($message->body_encoding === 'base64') {
            $decoded = base64_decode($body, true);

            return $decoded === false ? null : $decoded;
        }

        return $body;
    }

    /**
     * Keep only the headers the channel asked to store.
     *
     * Webhook headers routinely carry bearer tokens and signatures; storing
     * them wholesale would put credentials in a table the dashboard renders.
     *
     * @param  array<string, array<int, string|null>|string|null>  $headers
     * @param  array<int, string>  $keep
     * @return array<string, mixed>|null
     */
    public function filterHeaders(array $headers, array $keep): ?array
    {
        if ($keep === []) {
            return null;
        }

        if (in_array('*', $keep, true)) {
            return $headers;
        }

        $wanted = array_map(fn (string $header): string => strtolower($header), $keep);

        return array_intersect_key(
            array_change_key_case($headers),
            array_flip($wanted),
        );
    }

    /**
     * Where a kept body goes: whole in the row up to the artifact threshold,
     * to the artifact disk above it. A binary body is base64'd first — a text
     * column and the artifact's JSON envelope both need valid UTF-8.
     *
     * @return array<string, string|null>
     */
    private function storeBody(string $body, string $id, ?string $runId): array
    {
        $binary = ! mb_check_encoding($body, 'UTF-8');
        $stored = $binary ? base64_encode($body) : $body;

        $columns = [
            'body_encoding' => $binary ? 'base64' : 'utf8',
            'body_preview' => $binary ? null : $this->preview($body),
        ];

        if (strlen($stored) <= $this->payloads->threshold()) {
            return [...$columns, 'body' => $stored];
        }

        $artifact = $this->payloads->put($stored, ArtifactKind::Payload, ['run_id' => $runId, 'message_id' => $id]);

        return [...$columns, 'body_artifact_id' => $artifact['artifact_id']];
    }

    /**
     * A streamed body: read back whole when it fits in the row, otherwise
     * copied from its spool to an artifact without being held.
     *
     * @return array<string, string|null>
     */
    private function storeStreamed(StreamedBody $streamed, string $id, ?string $runId): array
    {
        rewind($streamed->spool);

        if ($streamed->bytes <= $this->payloads->threshold()) {
            return $this->storeBody((string) stream_get_contents($streamed->spool), $id, $runId);
        }

        /** @var int $length */
        $length = $this->config->get('impex.messages.preview_bytes', 2048);
        $head = (string) fread($streamed->spool, max(1, $length + 4));
        rewind($streamed->spool);

        return [
            'body_encoding' => 'utf8',
            'body_preview' => $this->preview(mb_check_encoding($head, 'UTF-8') ? $head : mb_strcut($head, 0, strlen($head), 'UTF-8')),
            'body_artifact_id' => $this->payloads->putStream($streamed->spool, ArtifactKind::Payload, ['run_id' => $runId, 'message_id' => $id]),
        ];
    }

    /**
     * Straight to the table, as rows are written: the ledger fires no model
     * events.
     *
     * @param  array<string, mixed>  $columns
     */
    private function update(MessageModel $message, array $columns): void
    {
        $this->db->table(Tables::name('messages'))->where('id', $message->getKey())->update($columns);

        $message->setRawAttributes([...$message->getAttributes(), ...$columns], sync: true);
    }

    private function preview(string $body): string
    {
        /** @var int $length */
        $length = $this->config->get('impex.messages.preview_bytes', 2048);

        return mb_strcut($body, 0, $length);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function json(array $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
