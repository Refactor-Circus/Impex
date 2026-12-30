<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Services;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Crypt;
use RefactorCircus\Impex\Domains\Channel\Contracts\MessageBuilder;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\SendResult;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Enums\BodyPolicy;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Channel\Support\JsonStreamValidator;
use RefactorCircus\Impex\Domains\Channel\Support\ValidatingStream;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Exceptions\MessageRefusedException;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Impex\Domains\Message\Services\MessageSettler;
use RuntimeException;
use Throwable;

/**
 * Records a message for an outbound channel, and sends a recorded one.
 *
 * The one way out: every send is a ledger row first, then one or more
 * attempts at that row through the channel's transport, each writing its
 * result on it. Impex::send() records on the caller's time and attempts from
 * a queued run (OutboundProcessor); a subscription delivery, which is already
 * on a queue and must keep its batches in order, does both at once with
 * send().
 *
 * Every channel carries JSON only: a payload that is not valid JSON, whole
 * or streamed, is refused before anything is recorded, and one without a
 * content type is sent as application/json.
 *
 * @internal Applications send with Impex::send().
 */
final class ChannelSender
{
    public function __construct(
        private readonly ChannelRegistry $channels,
        private readonly TransportManager $transports,
        private readonly MessageRecorder $recorder,
        private readonly MessageSettler $settler,
        private readonly Container $container,
    ) {}

    /**
     * Record a message and send it once, now. For work that is already in
     * the background and needs the outcome to go on.
     */
    public function send(string|ChannelConfig $channel, OutboundMessage $message): SendResult
    {
        $config = $this->available($channel);
        $message = $this->checked($config, $message);

        // Nothing rereads the body here, so a channel that keeps none never
        // stores it.
        $recorded = $this->record($config, $message, $config->bodyPolicy === BodyPolicy::None ? BodyPolicy::None : BodyPolicy::All);

        $result = $this->transmit($config, $recorded, $message);

        $this->settler->settle($recorded, failed: ! $result->successful);

        return $result;
    }

    /**
     * Send a recorded message once more, from what the ledger holds. One
     * that already went is not sent again.
     */
    public function attempt(MessageModel $message): SendResult
    {
        if ($message->sent_at !== null) {
            return new SendResult((string) $message->getKey(), true, $message->status_code, $message->duration_ms);
        }

        return $this->transmit($this->available($message->channel), $message, $this->restore($message));
    }

    /**
     * The channel, when messages can go out through it.
     *
     * @throws ChannelUnavailableException
     */
    public function available(string|ChannelConfig $channel): ChannelConfig
    {
        $config = $channel instanceof ChannelConfig ? $channel : $this->channels->get($channel);

        if ($config->direction !== Direction::Outbound) {
            throw ChannelUnavailableException::notOutbound($config->name);
        }

        if (! $config->isActive()) {
            throw ChannelUnavailableException::disabled($config->name);
        }

        if (! $this->transports->has($config->transport)) {
            throw ChannelUnavailableException::unknownTransport($config->name, $config->transport);
        }

        return $config;
    }

    /**
     * The message, once its payload is known to be JSON. A stream is read to
     * its end into a temp file here, since it cannot be read twice.
     *
     * @throws NonJsonPayloadException
     */
    public function checked(ChannelConfig $config, OutboundMessage $message): OutboundMessage
    {
        $kind = $message->contentType() === null ? 'json' : JsonStreamValidator::kind($message->contentType());

        if ($message->stream !== null) {
            if ($kind === null) {
                throw NonJsonPayloadException::streamType($config->name, (string) $message->contentType());
            }

            $stream = $message->stream instanceof ValidatingStream
                ? $message->stream
                : new ValidatingStream(Utils::streamFor($message->stream), ndjson: $kind === 'ndjson');

            $stream->drain();

            return $stream->failure() === null ? $message->prepared($stream) : throw $stream->failure();
        }

        if ($kind === null || $message->body === null || ! JsonStreamValidator::accepts($message->body, $kind)) {
            throw NonJsonPayloadException::outbound($config->name);
        }

        return $message->prepared();
    }

    /**
     * Write a checked message to the ledger, before anything is sent.
     *
     * What it takes to send it later that the ledger does not show (headers
     * the channel does not store, which may be secrets) goes with it as an
     * encrypted envelope.
     */
    public function record(ChannelConfig $config, OutboundMessage $message, BodyPolicy $policy = BodyPolicy::All, bool $envelope = false): MessageModel
    {
        $id = (new MessageModel)->newUniqueId();
        $message = $message->linked(['message_id' => $id]);
        $stream = $message->stream instanceof ValidatingStream ? $message->stream : null;

        return $this->recorder->record(
            direction: Direction::Outbound,
            channel: $config->name,
            transport: $config->transport,
            endpoint: $this->transports->driver($config->transport)->endpoint($config, $message),
            body: $message->body,
            method: $message->method,
            headers: $this->recorder->filterHeaders($message->headers, $config->storeHeaders),
            runId: $message->link('run_id'),
            stepId: $message->link('step_id'),
            idempotencyKey: $message->idempotencyKey,
            policy: $policy,
            deliveryId: $message->link('delivery_id'),
            streamed: $stream?->recorded(),
            id: $id,
            envelope: $envelope ? Crypt::encryptString((string) json_encode([
                'endpoint' => $message->endpoint,
                'method' => $message->method,
                'id' => $message->id,
                'headers' => $message->headers,
                'streamed' => $stream !== null,
            ], JSON_THROW_ON_ERROR)) : null,
            builder: $message->builder,
        );
    }

    /**
     * One attempt through the transport, its result written on the message.
     */
    private function transmit(ChannelConfig $config, MessageModel $recorded, OutboundMessage $message): SendResult
    {
        $message = $message->linked(['message_id' => (string) $recorded->getKey()]);
        $startedAt = microtime(true);

        try {
            $result = $this->carry($config, $message);
        } catch (Throwable $e) {
            $result = TransportResult::failed($e);
        }

        $duration = (int) round((microtime(true) - $startedAt) * 1000);

        $this->recorder->finish($recorded, $result, $duration, $config->storeHeaders);

        return new SendResult(
            messageId: (string) $recorded->getKey(),
            successful: $result->successful,
            statusCode: $result->statusCode,
            durationMs: $duration,
            error: $result->error,
            retryable: $result->retryable,
        );
    }

    private function carry(ChannelConfig $config, OutboundMessage $message): TransportResult
    {
        $transport = $this->transports->driver($config->transport);
        $built = $message->builder === null ? $message : $this->build($config, $message, $message->builder);

        if ($built === null) {
            return TransportResult::sent();
        }

        if ($built->stream instanceof ValidatingStream) {
            $built = $built->prepared($this->rewound($built->stream));
        }

        $result = $transport->send($config, $built);

        // Where it goes may only be known once it is built.
        return $message->builder === null || $result->endpoint !== null
            ? $result
            : $result->to($transport->endpoint($config, $built));
    }

    /**
     * What a message that carries only a reference sends, built now.
     */
    private function build(ChannelConfig $config, OutboundMessage $reference, string $class): ?OutboundMessage
    {
        $builder = class_exists($class) ? $this->container->make($class) : null;

        if (! $builder instanceof MessageBuilder) {
            throw MessageRefusedException::noBuilder($class);
        }

        $built = $builder->build($config, $reference);

        if ($built === null) {
            return null;
        }

        return $this->checked($config, new OutboundMessage(
            body: $built->body,
            stream: $built->stream,
            headers: [...$reference->headers, ...$built->headers],
            endpoint: $built->endpoint ?? $reference->endpoint,
            method: $built->method ?? $reference->method,
            id: $built->id ?? $reference->id,
            links: $reference->links,
        ));
    }

    /**
     * The message as it was accepted, read back from its row.
     */
    private function restore(MessageModel $message): OutboundMessage
    {
        $id = (string) $message->getKey();
        $envelope = $message->envelope ?? throw MessageRefusedException::bodyGone($id);
        $headers = is_array($envelope['headers'] ?? null) ? $envelope['headers'] : [];

        /** @var array<string, string> $headers */
        $restored = new OutboundMessage(
            headers: $headers,
            endpoint: is_string($envelope['endpoint'] ?? null) ? $envelope['endpoint'] : null,
            method: is_string($envelope['method'] ?? null) ? $envelope['method'] : null,
            id: is_string($envelope['id'] ?? null) ? $envelope['id'] : null,
            links: ['run_id' => $message->run_id, 'step_id' => $message->step_id, 'delivery_id' => $message->delivery_id],
            builder: $message->builder,
        );

        if (($envelope['streamed'] ?? false) === true) {
            $stream = $this->recorder->stream($message) ?? throw MessageRefusedException::bodyGone($id);
            $checked = new ValidatingStream(Utils::streamFor($stream), ndjson: JsonStreamValidator::kind($restored->contentType()) === 'ndjson');

            return $this->withPayload($restored, stream: $checked);
        }

        return $this->withPayload($restored, body: $this->recorder->bodyOrNull($message) ?? throw MessageRefusedException::bodyGone($id));
    }

    private function withPayload(OutboundMessage $message, ?string $body = null, ?ValidatingStream $stream = null): OutboundMessage
    {
        return new OutboundMessage(
            body: $body,
            stream: $stream,
            headers: $message->headers,
            endpoint: $message->endpoint,
            method: $message->method,
            id: $message->id,
            links: $message->links,
            builder: $message->builder,
        );
    }

    /**
     * A stream checked and read to its end, ready to be read from its start.
     */
    private function rewound(ValidatingStream $stream): ValidatingStream
    {
        if ($stream->bytes() === 0) {
            return $stream;
        }

        $copy = fopen('php://temp/maxmemory:'.(4 * 1024 * 1024), 'w+b');

        if ($copy === false) {
            throw new RuntimeException('Impex could not open a temp stream to send the body from.');
        }

        stream_copy_to_stream($stream->recorded()->spool, $copy);
        rewind($copy);

        return new ValidatingStream(Utils::streamFor($copy), $stream->ndjson);
    }
}
