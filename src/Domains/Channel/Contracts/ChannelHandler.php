<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Contracts;

use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;

/**
 * Picks the flow a message starts, for a channel in either direction whose
 * messages do not all go the same way. Name it as the channel's
 * `flow_handler`.
 */
interface ChannelHandler
{
    /**
     * The slug of the flow to start, or null for the channel's own: its
     * `flow`, or without one nothing for an inbound message and the built-in
     * send for an outbound one.
     *
     * Called once the message is recorded, on the request that sent it, so
     * keep it quick and leave the work to the flow.
     *
     * @param  array<array-key, mixed>  $payload  The decoded body. Empty for a
     *                                            message sent as a stream: read
     *                                            that with Impex::body().
     */
    public function flow(ChannelConfig $channel, MessageModel $message, array $payload): ?string;
}
