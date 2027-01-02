<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Subscription\Data\ListSubscribersData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListSubscribersAction` threw after it announced
 * `SubscribersListingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class SubscribersListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ListSubscribersData $filters,
        public ?Model $viewer = null,
    ) {}
}
