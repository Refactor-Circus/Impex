<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Data;

use JsonException;
use RefactorCircus\Impex\Domains\Channel\Contracts\MessageBuilder;

/**
 * One thing to send through an outbound channel: a JSON payload, whole or
 * streamed.
 *
 * Every channel carries JSON only, whatever its transport; ChannelSender
 * refuses a body or stream (one JSON document, or NDJSON with Content-Type:
 * application/x-ndjson) that is not JSON before anything is recorded or
 * sent. The channel supplies where and how;
 * the message supplies what. Anything set here wins over the channel's
 * options, so one channel can serve calls to several paths of the same
 * upstream.
 */
final readonly class OutboundMessage
{
    /**
     * @param  string|null  $body  The JSON payload, exactly as it is sent.
     * @param  mixed  $stream  A payload too large to hold in memory: a
     *                         resource or a PSR-7 stream of JSON or NDJSON.
     * @param  array<string, string>  $headers
     * @param  string|null  $endpoint  A URL, a path on the channel's disk, or
     *                                 the recipients of a mail channel.
     * @param  string|null  $idempotencyKey  Sent twice on a channel, the same
     *                                       key is one message and one run.
     * @param  array{run_id?: string|null, step_id?: string|null, delivery_id?: string|null, message_id?: string|null}  $links
     *                                                                                                                          The work that caused it: sent from inside a flow, the run and
     *                                                                                                                          step are filled in. Impex sets `message_id`, the ledger row.
     * @param  class-string<MessageBuilder>|null  $builder  Builds what is sent, at each
     *                                                      attempt, from the body, which is
     *                                                      then only a reference to it.
     */
    public function __construct(
        public ?string $body = null,
        public mixed $stream = null,
        public array $headers = [],
        public ?string $endpoint = null,
        public ?string $method = null,
        public ?string $id = null,
        public ?string $idempotencyKey = null,
        public array $links = [],
        public ?string $builder = null,
    ) {}

    /**
     * A JSON body.
     *
     * @param  array<int|string, mixed>  $data
     * @param  array<string, string>  $headers
     * @param  array{run_id?: string|null, step_id?: string|null, delivery_id?: string|null}  $links
     *
     * @throws JsonException
     */
    public static function json(
        array $data,
        array $headers = [],
        ?string $endpoint = null,
        ?string $method = null,
        ?string $id = null,
        ?string $idempotencyKey = null,
        array $links = [],
    ): self {
        return new self(
            body: json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            headers: ['Content-Type' => 'application/json', ...$headers],
            endpoint: $endpoint,
            method: $method,
            id: $id,
            idempotencyKey: $idempotencyKey,
            links: $links,
        );
    }

    /**
     * The Content-Type header the message names, in any case, or null.
     */
    public function contentType(): ?string
    {
        foreach ($this->headers as $name => $value) {
            if (strtolower($name) === 'content-type') {
                return $value;
            }
        }

        return null;
    }

    /**
     * The same message with a content type (application/json unless it
     * names one) and, for a streamed one, the stream as it is sent.
     */
    public function prepared(mixed $stream = null): self
    {
        return new self(
            body: $this->body,
            stream: $stream ?? $this->stream,
            headers: $this->contentType() === null ? ['Content-Type' => 'application/json', ...$this->headers] : $this->headers,
            endpoint: $this->endpoint,
            method: $this->method,
            id: $this->id,
            idempotencyKey: $this->idempotencyKey,
            links: $this->links,
            builder: $this->builder,
        );
    }

    /**
     * The same message with links added; those it already names win.
     *
     * @param  array<string, string|null>  $links
     */
    public function linked(array $links): self
    {
        /** @var array{run_id?: string|null, step_id?: string|null, delivery_id?: string|null, message_id?: string|null} $merged */
        $merged = [...$links, ...array_filter($this->links, fn (?string $id): bool => $id !== null)];

        return new self(
            body: $this->body,
            stream: $this->stream,
            headers: $this->headers,
            endpoint: $this->endpoint,
            method: $this->method,
            id: $this->id,
            idempotencyKey: $this->idempotencyKey,
            links: $merged,
            builder: $this->builder,
        );
    }

    public function link(string $key): ?string
    {
        return $this->links[$key] ?? null;
    }
}
