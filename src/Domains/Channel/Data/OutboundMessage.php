<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Data;

use JsonException;

/**
 * One thing to send through an outbound channel: a JSON payload.
 *
 * Every channel carries JSON only, whatever its transport; ChannelSender
 * refuses anything else before it leaves. The channel supplies where and how;
 * the message supplies what. Anything set here wins over the channel's
 * options, so one channel can serve calls to several paths of the same
 * upstream.
 */
final readonly class OutboundMessage
{
    /**
     * @param  string|null  $body  The JSON payload, exactly as it is sent.
     * @param  array<string, string>  $headers
     * @param  string|null  $endpoint  A URL, a path on the channel's disk, or
     *                                 the recipients of a mail channel.
     * @param  array{run_id?: string|null, step_id?: string|null, delivery_id?: string|null}  $links
     */
    public function __construct(
        public ?string $body = null,
        public array $headers = [],
        public ?string $endpoint = null,
        public ?string $method = null,
        public ?string $id = null,
        public ?string $idempotencyKey = null,
        public array $links = [],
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
     * The same message with a content type: application/json, unless it
     * already names one (in any case).
     */
    public function withJsonContentType(): self
    {
        foreach (array_keys($this->headers) as $name) {
            if (strtolower($name) === 'content-type') {
                return $this;
            }
        }

        return new self(
            body: $this->body,
            headers: ['Content-Type' => 'application/json', ...$this->headers],
            endpoint: $this->endpoint,
            method: $this->method,
            id: $this->id,
            idempotencyKey: $this->idempotencyKey,
            links: $this->links,
        );
    }

    /**
     * The payload, decoded: the array a mail handler builds from.
     *
     * @return array<int|string, mixed>
     */
    public function payload(): array
    {
        $payload = json_decode((string) $this->body, true);

        return is_array($payload) ? $payload : ['value' => $payload];
    }

    public function link(string $key): ?string
    {
        return $this->links[$key] ?? null;
    }
}
