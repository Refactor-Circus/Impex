<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Actions;

use RefactorCircus\Impex\Domains\Run\Events\RunRetriedActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunRetryingActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunRetryingFailedActionEvent;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Impex;
use Throwable;

final class RetryRunAction
{
    public function __construct(private readonly Impex $impex) {}

    public function execute(RunModel $run): RunModel
    {
        RunRetryingActionEvent::dispatch($run);

        try {
            $result = $this->perform($run);
        } catch (Throwable $exception) {
            RunRetryingFailedActionEvent::dispatch($exception, $run);

            throw $exception;
        }

        RunRetriedActionEvent::dispatch($result);

        return $result;
    }

    private function perform(RunModel $run): RunModel
    {
        return $this->impex->retry($run);
    }
}
