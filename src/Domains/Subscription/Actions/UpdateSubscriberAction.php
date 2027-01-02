<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Impex\Domains\Subscription\Data\UpdateSubscriberData;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberUpdatedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberUpdatingActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberUpdatingFailedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use Throwable;

final class UpdateSubscriberAction
{
    public function execute(SubscriberModel $subscriber, UpdateSubscriberData $data): SubscriberModel
    {
        SubscriberUpdatingActionEvent::dispatch($subscriber, $data);

        try {
            DB::transaction(fn (): bool => $subscriber->fill($data->toArray())->save());
        } catch (Throwable $exception) {
            SubscriberUpdatingFailedActionEvent::dispatch($exception, $subscriber, $data);

            throw $exception;
        }

        SubscriberUpdatedActionEvent::dispatch($subscriber);

        return $subscriber;
    }
}
