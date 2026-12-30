<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Flows;

use RefactorCircus\Impex\Domains\Flow\Support\Flow;

/**
 * What a message on an outbound channel without a flow of its own starts: it
 * is sent through the channel's transport, retried as the channel says.
 */
final class SendMessageFlow extends Flow
{
    public const string SLUG = 'impex:send';

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        /** @var array<string, mixed> $result */
        $result = $this->deliver()->run();

        return $result;
    }
}
