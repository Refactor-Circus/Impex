<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Channel\Data\CreateChannelData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `CreateChannelAction` threw after it announced
 * `ChannelCreatingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class ChannelCreatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public CreateChannelData $data,
        public ?Model $owner = null,
    ) {}
}
