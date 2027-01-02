<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Run\Data\SearchRunsData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `SearchRunsAction` threw after it announced `RunsSearchingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class RunsSearchingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public SearchRunsData $data,
        public ?Model $viewer = null,
    ) {}
}
