<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Actions;

use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberShowingActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberShowingFailedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberShownActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use Throwable;

final class ShowSubscriberAction
{
    public function execute(SubscriberModel $subscriber): SubscriberModel
    {
        SubscriberShowingActionEvent::dispatch($subscriber);

        try {
            $subscriber->loadCount('subscriptions');
        } catch (Throwable $exception) {
            SubscriberShowingFailedActionEvent::dispatch($exception, $subscriber);

            throw $exception;
        }

        SubscriberShownActionEvent::dispatch($subscriber);

        return $subscriber;
    }
}
