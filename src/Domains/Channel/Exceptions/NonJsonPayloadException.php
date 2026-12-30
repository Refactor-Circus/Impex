<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Exceptions;

use RefactorCircus\Impex\Domains\Run\Contracts\DoNotRetry;
use RefactorCircus\Impex\Exceptions\ImpexException;

/**
 * A channel was handed something other than a JSON payload. Every channel,
 * whatever its transport, carries JSON only.
 */
final class NonJsonPayloadException extends ImpexException implements DoNotRetry
{
    /** Where a stream stopped being JSON, in bytes from its start. */
    public ?int $offset = null;

    /**
     * A stream that stopped being JSON part way through.
     */
    public static function invalidAt(int $offset, string $reason): self
    {
        $exception = new self(sprintf('The payload is not valid JSON at byte %d: %s.', $offset, $reason));
        $exception->offset = $offset;

        return $exception;
    }

    /**
     * A stream whose content type is neither JSON nor NDJSON.
     */
    public static function streamType(string $channel, string $type): self
    {
        return new self(sprintf('The channel [%s] sends JSON only, and a stream must be application/json or application/x-ndjson, not [%s].', $channel, $type));
    }

    public static function outbound(string $channel): self
    {
        return new self(sprintf('The channel [%s] sends JSON only, and the payload is not valid JSON. Send an array, or a JSON string.', $channel));
    }
}
