<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * A subscription follows its subscriber through the Gate, so whichever
 * subscriber policy is registered decides: `view` on the subscriber reads
 * it, `update` on the subscriber changes it. The `impex.subscriptions.*`
 * abilities allow the same on every subscription.
 */
class SubscriptionPolicy extends Policy
{
    /**
     * Every subscription with `impex.subscriptions.view`; otherwise only
     * those of the user's own subscribers, for a user who owns some.
     */
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'impex.subscriptions.view') || $this->ownsAny($user, SubscriberModel::class);
    }

    public function view(Model $user, SubscriptionModel $subscription): bool
    {
        return $this->holds($user, 'impex.subscriptions.view')
            || $this->allowsOnParent($user, 'view', $subscription->subscriber);
    }

    public function create(Model $user, SubscriberModel $subscriber): bool
    {
        return $this->holds($user, 'impex.subscriptions.create')
            || $this->allowsOnParent($user, 'update', $subscriber);
    }

    /**
     * Editing it, changing its subjects, pinging its endpoint or rotating
     * its signing secret.
     */
    public function update(Model $user, SubscriptionModel $subscription): bool
    {
        return $this->holds($user, 'impex.subscriptions.update')
            || $this->allowsOnParent($user, 'update', $subscription->subscriber);
    }

    public function delete(Model $user, SubscriptionModel $subscription): bool
    {
        return $this->holds($user, 'impex.subscriptions.delete')
            || $this->allowsOnParent($user, 'update', $subscription->subscriber);
    }

    /**
     * A full export of what the subscription follows.
     */
    public function export(Model $user, SubscriptionModel $subscription): bool
    {
        return $this->holds($user, 'impex.subscriptions.export')
            || $this->allowsOnParent($user, 'update', $subscription->subscriber);
    }

    /**
     * The streams a subscription can follow, a catalogue the application
     * declares in code.
     */
    public function viewStreams(Model $user): bool
    {
        return $this->holds($user, 'impex.streams.view');
    }
}
