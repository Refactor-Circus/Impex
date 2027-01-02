<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Impex\Domains\Run\Data\AttachRunOwnerData;
use RefactorCircus\Impex\Domains\Run\Events\RunOwnerAttachedActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunOwnerAttachingActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunOwnerAttachingFailedActionEvent;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Models\RunOwnerModel;
use Throwable;

final class AttachRunOwnerAction
{
    public function execute(RunModel $run, AttachRunOwnerData $data): RunOwnerModel
    {
        RunOwnerAttachingActionEvent::dispatch($run, $data);

        try {
            $result = $this->perform($run, $data);
        } catch (Throwable $exception) {
            RunOwnerAttachingFailedActionEvent::dispatch($exception, $run, $data);

            throw $exception;
        }

        RunOwnerAttachedActionEvent::dispatch($run, $result);

        return $result;
    }

    private function perform(RunModel $run, AttachRunOwnerData $data): RunOwnerModel
    {
        /** @var RunOwnerModel $owner */
        $owner = DB::transaction(fn (): RunOwnerModel => $run->owners()->firstOrCreate($data->toArray()));

        return $owner;
    }
}
