<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Actions;

use RefactorCircus\Impex\Domains\Run\Events\RunShowingActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunShowingFailedActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunShownActionEvent;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use Throwable;

final class ShowRunAction
{
    public function execute(RunModel $run): RunModel
    {
        RunShowingActionEvent::dispatch($run);

        try {
            $result = $this->perform($run);
        } catch (Throwable $exception) {
            RunShowingFailedActionEvent::dispatch($exception, $run);

            throw $exception;
        }

        RunShownActionEvent::dispatch($result);

        return $result;
    }

    private function perform(RunModel $run): RunModel
    {
        return $run->load(['owners', 'forwardSteps']);
    }
}
