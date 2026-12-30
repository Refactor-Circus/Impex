<?php

declare(strict_types=1);

namespace Workbench\App\Bench;

use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;

/**
 * An endpoint that accepts everything at once, still recorded in the ledger
 * by Impex, so a benchmark measures Impex rather than the network or an HTTP fake that
 * keeps every request in memory.
 */
final class InstantTransport implements Transport
{
    public static int $sent = 0;

    public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
    {
        return (string) $channel->option('url');
    }

    public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
    {
        self::$sent++;

        return TransportResult::sent(200, method: 'POST');
    }
}
