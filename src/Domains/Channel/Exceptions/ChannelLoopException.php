<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Exceptions;

use RefactorCircus\Impex\Domains\Run\Contracts\DoNotRetry;
use RefactorCircus\Impex\Exceptions\ImpexException;

/**
 * A flow sent to the channel that started it, which would start it again.
 */
final class ChannelLoopException extends ImpexException implements DoNotRetry
{
    public static function channel(string $channel): self
    {
        return new self(sprintf(
            'A message on the channel [%s] started the run sending to it, so the send would start that flow again and never end. '.
            'To send the message the flow was started with, use $this->deliver().',
            $channel,
        ));
    }
}
