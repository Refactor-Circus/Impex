<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Data;

/**
 * That a message was accepted: recorded in the ledger, with a run queued to
 * send it. It says nothing about delivery, which the message and the run do
 * once it has been tried.
 */
final readonly class Receipt
{
    public function __construct(
        public string $messageId,
        public string $runId,
    ) {}
}
