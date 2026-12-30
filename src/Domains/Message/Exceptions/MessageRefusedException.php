<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Exceptions;

use RefactorCircus\Impex\Domains\Run\Contracts\DoNotRetry;
use RefactorCircus\Impex\Exceptions\ImpexException;

/**
 * A message that cannot be sent however often it is tried: the other side
 * refused its payload, or the ledger no longer has it.
 */
final class MessageRefusedException extends ImpexException implements DoNotRetry
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function gone(string $messageId): self
    {
        return new self(sprintf('The message [%s] is no longer in the ledger, so it cannot be sent.', $messageId));
    }

    public static function bodyGone(string $messageId): self
    {
        return new self(sprintf('The ledger no longer has the body of the message [%s] (its channel\'s body policy, or an expired artifact), so it cannot be sent.', $messageId));
    }

    public static function noBuilder(string $class): self
    {
        return new self(sprintf('The message is built by [%s], which is not a MessageBuilder, so it cannot be sent.', $class));
    }

    public static function notOutbound(string $messageId): self
    {
        return new self(sprintf('The message [%s] is not an outbound one, so there is no send to report on.', $messageId));
    }

    public static function noMessage(string $flow): self
    {
        return new self(sprintf('The run of [%s] was not started by a message, so it has nothing to deliver. Send through a channel with Impex::send().', $flow));
    }
}
