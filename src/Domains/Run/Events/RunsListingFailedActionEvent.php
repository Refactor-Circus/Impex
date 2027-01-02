<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Run\Data\ListRunsData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListRunsAction` threw after it announced `RunsListingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class RunsListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ListRunsData $filters,
        public ?Model $viewer = null,
    ) {}
}
