<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Message\Data\ListMessagesData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListMessagesAction` threw after it announced
 * `MessagesListingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class MessagesListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ListMessagesData $filters,
        public ?Model $viewer = null,
    ) {}
}
