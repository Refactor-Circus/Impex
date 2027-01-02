<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RotateChannelSecretAction` threw after it announced
 * `ChannelSecretRotatingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class ChannelSecretRotatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ChannelModel $channel,
    ) {}
}
