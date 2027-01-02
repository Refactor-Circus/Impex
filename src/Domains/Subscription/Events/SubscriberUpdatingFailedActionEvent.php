<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Subscription\Data\UpdateSubscriberData;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `UpdateSubscriberAction` threw after it announced
 * `SubscriberUpdatingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class SubscriberUpdatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public SubscriberModel $subscriber,
        public UpdateSubscriberData $data,
    ) {}
}
