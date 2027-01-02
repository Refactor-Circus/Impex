<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Subscription\Data\ListSubscriptionsData;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListSubscriptionsAction` threw after it announced
 * `SubscriptionsListingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class SubscriptionsListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ListSubscriptionsData $filters,
        public ?SubscriberModel $subscriber = null,
    ) {}
}
