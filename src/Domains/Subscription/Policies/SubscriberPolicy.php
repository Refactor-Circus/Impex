<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * A subscriber belongs to whoever created it on the operator API — the user
 * looking after that vendor — who manages it with no ability. The
 * `impex.subscribers.*` abilities allow the same on every subscriber.
 * Subscribers themselves never reach this policy: their own API
 * authenticates them as the subscriber.
 */
class SubscriberPolicy extends Policy
{
    /**
     * Every subscriber with `impex.subscribers.view`; otherwise only the
     * user's own, for a user who owns some or may register them.
     */
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'impex.subscribers.view')
            || $this->holds($user, 'impex.subscribers.create')
            || $this->ownsAny($user, SubscriberModel::class);
    }

    public function view(Model $user, SubscriberModel $subscriber): bool
    {
        return $subscriber->isOwnedBy($user) || $this->holds($user, 'impex.subscribers.view');
    }

    public function create(Model $user): bool
    {
        return $this->holds($user, 'impex.subscribers.create');
    }

    public function update(Model $user, SubscriberModel $subscriber): bool
    {
        return $subscriber->isOwnedBy($user) || $this->holds($user, 'impex.subscribers.update');
    }

    public function delete(Model $user, SubscriberModel $subscriber): bool
    {
        return $subscriber->isOwnedBy($user) || $this->holds($user, 'impex.subscribers.delete');
    }
}
