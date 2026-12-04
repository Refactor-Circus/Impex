<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Flow\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * Flow overrides are application-wide settings with no owner. Reading the
 * catalogue they shape needs `impex.flows.view`; changing one — pausing a
 * flow or rescheduling it — has no route and is denied. An application that
 * lets someone change them points `impex.policies` at its own policy.
 */
class FlowOverridePolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'impex.flows.view');
    }

    public function view(Model $user): bool
    {
        return $this->holds($user, 'impex.flows.view');
    }
}
