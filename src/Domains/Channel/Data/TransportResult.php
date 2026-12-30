<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Data;

use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Run\Contracts\DoNotRetry;
use Throwable;

/**
 * What a transport says came of sending a message once.
 *
 * Impex writes it on the message. Everything but the outcome is optional:
 * leave out what the transport does not know.
 */
final readonly class TransportResult
{
    /**
     * @param  array<string, mixed>|null  $error  Why it failed, with a `message`.
     * @param  string|null  $response  What the other side answered. Its start
     *                                 is kept as the message's preview.
     * @param  bool  $retryable  Whether a failed send is worth trying again.
     * @param  string|null  $endpoint  Where it went, when only known by now.
     * @param  array<string, array<int, string|null>|string|null>|null  $headers
     *                                                                            What it was sent with; the channel's `store_headers`
     *                                                                            decides which are kept.
     */
    private function __construct(
        public bool $successful,
        public ?int $statusCode = null,
        public ?array $error = null,
        public ?string $response = null,
        public bool $retryable = true,
        public ?string $endpoint = null,
        public ?string $method = null,
        public ?array $headers = null,
    ) {}

    /**
     * The other side took it.
     *
     * @param  array<string, array<int, string|null>|string|null>|null  $headers
     */
    public static function sent(?int $statusCode = null, ?string $response = null, ?string $endpoint = null, ?string $method = null, ?array $headers = null): self
    {
        return new self(true, $statusCode, response: $response, endpoint: $endpoint, method: $method, headers: $headers);
    }

    /**
     * It did not go, or the other side refused it.
     *
     * An exception is never worth retrying when it is a DoNotRetry or says
     * the channel is not set up; anything else is unless `$retryable` says
     * otherwise.
     *
     * @param  Throwable|array<string, mixed>|string  $error
     * @param  array<string, array<int, string|null>|string|null>|null  $headers
     */
    public static function failed(Throwable|array|string $error, ?int $statusCode = null, ?string $response = null, bool $retryable = true, ?string $endpoint = null, ?string $method = null, ?array $headers = null): self
    {
        return new self(
            successful: false,
            statusCode: $statusCode,
            error: match (true) {
                is_string($error) => ['message' => $error],
                is_array($error) => $error,
                $error instanceof NonJsonPayloadException => ['message' => $error->getMessage(), 'class' => $error::class, 'offset' => $error->offset],
                default => ['message' => $error->getMessage(), 'class' => $error::class],
            },
            response: $response,
            retryable: $retryable && ! $error instanceof DoNotRetry && ! $error instanceof ChannelUnavailableException,
            endpoint: $endpoint,
            method: $method,
            headers: $headers,
        );
    }

    /**
     * The same result, saying where the message went.
     */
    public function to(string $endpoint): self
    {
        return new self($this->successful, $this->statusCode, $this->error, $this->response, $this->retryable, $endpoint, $this->method, $this->headers);
    }
}
