<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Services;

use GuzzleHttp\Psr7\Utils;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Channel\Support\JsonStreamValidator;
use RefactorCircus\Impex\Domains\Channel\Support\ValidatingStream;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;

/**
 * Sends a message through a named outbound channel.
 *
 * The one way out: a subscription delivery, a feed upload and a one-off API
 * call all come through here, so each is sent the channel's way and recorded.
 * Every channel carries JSON only: a payload that is not valid JSON is
 * refused before anything leaves, and one without a content type is sent as
 * application/json. A streamed payload is JSON or NDJSON by its content
 * type, and is checked as the transport reads it (ValidatingStream): the
 * first invalid byte stops the send, which the transport records as failed.
 */
final class ChannelSender
{
    public function __construct(
        private readonly ChannelRegistry $channels,
        private readonly TransportManager $transports,
    ) {}

    public function send(string|ChannelConfig $channel, OutboundMessage $message): Receipt
    {
        $config = $channel instanceof ChannelConfig ? $channel : $this->channels->get($channel);

        if ($config->direction !== Direction::Outbound) {
            throw ChannelUnavailableException::notOutbound($config->name);
        }

        if (! $config->isActive()) {
            throw ChannelUnavailableException::disabled($config->name);
        }

        if (! $this->transports->has($config->transport)) {
            throw ChannelUnavailableException::unknownTransport($config->name, $config->transport);
        }

        $kind = $message->contentType() === null ? 'json' : JsonStreamValidator::kind($message->contentType());

        if ($message->stream !== null) {
            if ($kind === null) {
                throw NonJsonPayloadException::streamType($config->name, (string) $message->contentType());
            }

            $stream = $message->stream instanceof ValidatingStream
                ? $message->stream
                : new ValidatingStream(Utils::streamFor($message->stream), ndjson: $kind === 'ndjson');

            return $this->transports->driver($config->transport)->send($config, $message->prepared($stream));
        }

        if ($kind === null || $message->body === null || ! JsonStreamValidator::accepts($message->body, $kind)) {
            throw NonJsonPayloadException::outbound($config->name);
        }

        return $this->transports->driver($config->transport)->send($config, $message->prepared());
    }
}
