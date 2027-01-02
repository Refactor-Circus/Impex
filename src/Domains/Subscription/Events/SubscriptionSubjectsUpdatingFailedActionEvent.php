<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Subscription\Data\UpdateSubscriptionSubjectsData;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `UpdateSubscriptionSubjectsAction` threw after it announced
 * `SubscriptionSubjectsUpdatingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class SubscriptionSubjectsUpdatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public SubscriptionModel $subscription,
        public UpdateSubscriptionSubjectsData $data,
    ) {}
}
