<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Services;

use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelLoopException;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;

/**
 * Refuses a send that would start again the flow it comes from.
 *
 * Walks back from the run doing the sending: the message that started it,
 * the run that sent that message, and so on, through parent runs too. A
 * channel met twice on the way is a loop, directly or through others.
 */
final class LoopGuard
{
    /**
     * How far back to look. Longer chains than this do not occur, and a
     * broken link must not walk for ever.
     */
    private const int MAX_HOPS = 50;

    /**
     * @throws ChannelLoopException
     */
    public function check(string $channel, ?string $runId): void
    {
        for ($hop = 0; $runId !== null && $hop < self::MAX_HOPS; $hop++) {
            $message = MessageModel::query()
                ->where('started_run_id', $runId)
                ->first(['id', 'channel', 'run_id']);

            if ($message?->channel === $channel) {
                throw ChannelLoopException::channel($channel);
            }

            $previous = $message instanceof MessageModel
                ? $message->run_id
                : RunModel::query()->whereKey($runId)->value('parent_run_id');

            $runId = is_string($previous) ? $previous : null;
        }
    }
}
