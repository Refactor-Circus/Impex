<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Exceptions;

use RefactorCircus\Impex\Exceptions\ImpexException;

/**
 * A channel was handed something other than a JSON payload. Every channel,
 * whatever its transport, carries JSON only.
 */
final class NonJsonPayloadException extends ImpexException
{
    public static function outbound(string $channel): self
    {
        return new self(sprintf('The channel [%s] sends JSON only, and the payload is not valid JSON. Send an array, or a JSON string.', $channel));
    }

    public static function stream(string $channel): self
    {
        return new self(sprintf('The channel [%s] sends JSON only, and a stream cannot be checked before it leaves. Send the JSON as a string.', $channel));
    }
}
