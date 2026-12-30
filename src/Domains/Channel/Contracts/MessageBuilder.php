<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Contracts;

use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;

/**
 * Builds what a message sends at the moment it is sent.
 *
 * A message that names one (`OutboundMessage::$builder`) carries a reference
 * in its body, such as ids, rather than the payload. The ledger holds only
 * the reference, and every attempt, a retry or a replay included, builds the
 * payload from what is true then. For data that may be deleted between the
 * accept and the send, or that must not be stored twice.
 */
interface MessageBuilder
{
    /**
     * The message to send, from the reference; null when nothing is left to
     * send, which completes the message without a send.
     *
     * An exception is a failed attempt, retried as any other, and its text is
     * recorded: keep the data out of it.
     */
    public function build(ChannelConfig $channel, OutboundMessage $reference): ?OutboundMessage;
}
