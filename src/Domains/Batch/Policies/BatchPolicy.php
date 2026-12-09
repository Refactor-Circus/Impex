<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Batch\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Domains\Batch\Models\BatchModel;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * A batch is one step of its run, so reading it needs `view` on the run, or
 * `impex.batches.view` for every batch. No ability changes it.
 */
class BatchPolicy extends Policy
{
    public function viewAny(Model $user, RunModel $run): bool
    {
        return $this->holds($user, 'impex.batches.view') || $this->allowsOnRun($user, 'view', $run);
    }

    public function view(Model $user, BatchModel $batch): bool
    {
        return $this->holds($user, 'impex.batches.view') || $this->allowsOnRun($user, 'view', $batch->run);
    }
}
