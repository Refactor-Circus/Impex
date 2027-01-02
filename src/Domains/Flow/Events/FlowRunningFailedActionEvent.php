<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Flow\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Flow\Data\RunFlowData;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `RunFlowAction` threw after it announced `FlowRunningActionEvent`. Carries
 * what that event does, plus the exception, which still reaches the caller.
 */
final class FlowRunningFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $slug,
        public RunFlowData $data,
        public RunTrigger $trigger,
        public ?Model $owner = null,
    ) {}
}
