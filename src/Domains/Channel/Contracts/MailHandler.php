<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Contracts;

use Illuminate\Contracts\Mail\Mailable;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;

/**
 * Builds the mail a mail channel sends from its JSON payload.
 *
 * A mail channel carries JSON like every other channel: the ledger records
 * the payload, and a replay (edited or not) goes back through the handler.
 * Name the handler in the channel's `options.handler`; without one,
 * DefaultMailHandler is used.
 */
interface MailHandler
{
    /**
     * @param  array<int|string, mixed>  $payload
     */
    public function build(array $payload, ChannelConfig $channel): Mailable;
}
