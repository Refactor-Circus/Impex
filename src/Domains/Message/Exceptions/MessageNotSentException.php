<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Exceptions;

use RefactorCircus\Impex\Exceptions\ImpexException;

/**
 * An attempt to send a message failed, and is worth making again.
 */
final class MessageNotSentException extends ImpexException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
