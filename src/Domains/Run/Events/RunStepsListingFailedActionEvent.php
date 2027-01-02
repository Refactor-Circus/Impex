<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Run\Data\ListRunStepsData;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListRunStepsAction` threw after it announced
 * `RunStepsListingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class RunStepsListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public RunModel $run,
        public ListRunStepsData $filters,
    ) {}
}
