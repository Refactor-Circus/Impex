<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Actions;

use Illuminate\Database\Eloquent\Collection;
use RefactorCircus\Impex\Domains\Run\Events\RunOwnersListedActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunOwnersListingActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunOwnersListingFailedActionEvent;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Models\RunOwnerModel;
use Throwable;

final class ListRunOwnersAction
{
    /**
     * @return Collection<int, RunOwnerModel>
     */
    public function execute(RunModel $run): Collection
    {
        RunOwnersListingActionEvent::dispatch($run);

        try {
            $result = $this->perform($run);
        } catch (Throwable $exception) {
            RunOwnersListingFailedActionEvent::dispatch($exception, $run);

            throw $exception;
        }

        RunOwnersListedActionEvent::dispatch($run, $result);

        return $result;
    }

    /**
     * @return Collection<int, RunOwnerModel>
     */
    private function perform(RunModel $run): Collection
    {
        return $run->owners()->get();
    }
}
