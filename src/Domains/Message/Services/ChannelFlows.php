<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Services;

use Illuminate\Contracts\Container\Container;
use RefactorCircus\Impex\Domains\Channel\Contracts\ChannelHandler;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;

/**
 * Which flow a channel's message starts, in either direction: the one its
 * handler picks, or else the one the channel names.
 */
final class ChannelFlows
{
    public function __construct(private readonly Container $container) {}

    /**
     * Whether the channel names a flow, or something that picks one.
     */
    public function any(ChannelConfig $channel): bool
    {
        return $channel->flow !== null || $channel->flowHandler !== null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function for(ChannelConfig $channel, MessageModel $message, array $payload): ?string
    {
        if ($channel->flowHandler === null) {
            return $channel->flow;
        }

        // A stored channel's options come from an API caller, so any other
        // class is refused rather than resolved.
        if (! is_a($channel->flowHandler, ChannelHandler::class, true)) {
            throw ChannelUnavailableException::invalidFlowHandler($channel->name);
        }

        return $this->container->make($channel->flowHandler)->flow($channel, $message, $payload) ?? $channel->flow;
    }
}
