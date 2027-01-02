<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListStreamsAction` threw after it announced `StreamsListingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class StreamsListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    //

    public function __construct(
        public Throwable $exception,
    ) {}
}
