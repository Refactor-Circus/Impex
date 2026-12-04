<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Models\RunOwnerModel;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for runs.
 *
 * A run's owners — any model attached to it through `impex_run_owners`, in
 * any role — may do anything with it, and any ability an application adds
 * works for owners without a method here. Everyone else needs the matching
 * `impex.runs.*` ability, which allows it on every run. Point
 * `impex.policies` at your own class to replace this one.
 */
class RunPolicy extends Policy
{
    /**
     * Listing runs: every run with `impex.runs.view`, otherwise only the
     * user's own, for a user who owns some or may start them.
     */
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'impex.runs.view')
            || $this->holds($user, 'impex.runs.start')
            || $this->ownsAny($user, RunOwnerModel::class);
    }

    /**
     * Starting a flow, which makes the user the run's owner. The slug is
     * passed so a replacement policy can restrict which flows.
     */
    public function create(Model $user, ?string $flow = null): bool
    {
        return $this->holds($user, 'impex.runs.start');
    }

    public function view(Model $user, RunModel $run): bool
    {
        return $this->owns($user, $run) || $this->holds($user, 'impex.runs.view');
    }

    /**
     * No action updates a run, so only its owners may, as an application's
     * own code decides.
     */
    public function update(Model $user, RunModel $run): bool
    {
        return $this->owns($user, $run);
    }

    /**
     * No action deletes a run (`impex:prune` does), so only its owners may,
     * as an application's own code decides.
     */
    public function delete(Model $user, RunModel $run): bool
    {
        return $this->owns($user, $run);
    }

    public function cancel(Model $user, RunModel $run): bool
    {
        return $this->owns($user, $run) || $this->holds($user, 'impex.runs.cancel');
    }

    public function retry(Model $user, RunModel $run): bool
    {
        return $this->owns($user, $run) || $this->holds($user, 'impex.runs.retry');
    }

    public function signal(Model $user, RunModel $run): bool
    {
        return $this->owns($user, $run) || $this->holds($user, 'impex.runs.signal');
    }

    /**
     * Attaching or detaching owners, which decides who else may see the run.
     */
    public function share(Model $user, RunModel $run): bool
    {
        return $this->owns($user, $run) || $this->holds($user, 'impex.runs.share');
    }

    /**
     * The engine's retention, limits and artifact settings (the dashboard's
     * settings panel). They belong to no run, so no owner reads them.
     */
    public function viewSettings(Model $user): bool
    {
        return $this->holds($user, 'impex.settings.view');
    }

    /**
     * Any other ability is granted to the run's owners.
     *
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $ability, array $arguments): bool
    {
        [$user, $run] = $arguments + [null, null];

        return $user instanceof Model && $run instanceof RunModel && $this->owns($user, $run);
    }
}
