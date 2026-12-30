<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Contracts;

use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;

/**
 * How bytes leave the application: HTTP, mail, a file on a disk.
 *
 * A transport only sends, and says what came of it. Impex records the
 * message before it calls the transport and writes the result on it after,
 * and it decides whether a failure is tried again. Register your own with
 * Impex::transports()->extend($name, $factory).
 *
 * The same message may be sent more than once: a failed attempt is retried,
 * and a worker can die after the other side answered. `$message->link('message_id')`
 * is the same on every attempt, for transports that can send it along.
 */
interface Transport
{
    /**
     * Where the message is going, as the ledger shows it. Called when the
     * message is accepted, before anything is sent, so leave out any secret
     * and throw when the channel does not say where.
     *
     * @throws ChannelUnavailableException
     */
    public function endpoint(ChannelConfig $channel, OutboundMessage $message): string;

    /**
     * Send it. A failure is a failed result; an exception counts as one too.
     */
    public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult;
}
