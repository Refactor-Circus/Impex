<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Actions;

use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionShowingActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionShowingFailedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionShownActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;
use Throwable;

final class ShowSubscriptionAction
{
    public function execute(SubscriptionModel $subscription): SubscriptionModel
    {
        SubscriptionShowingActionEvent::dispatch($subscription);

        try {
            $subscription->loadMissing(['channel', 'subscriber']);
        } catch (Throwable $exception) {
            SubscriptionShowingFailedActionEvent::dispatch($exception, $subscription);

            throw $exception;
        }

        SubscriptionShownActionEvent::dispatch($subscription);

        return $subscription;
    }
}
