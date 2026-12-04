<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Domains\Subscription\Models\DeliveryModel;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * Deliveries are read-only, and follow their subscription: `view` on it
 * reads them, or `impex.deliveries.view` reads every subscription's.
 */
class DeliveryPolicy extends Policy
{
    public function viewAny(Model $user, ?SubscriptionModel $subscription = null): bool
    {
        return $this->holds($user, 'impex.deliveries.view')
            || $this->allowsOnParent($user, 'view', $subscription);
    }

    public function view(Model $user, DeliveryModel $delivery): bool
    {
        return $this->holds($user, 'impex.deliveries.view')
            || $this->allowsOnParent($user, 'view', $delivery->subscription);
    }
}
