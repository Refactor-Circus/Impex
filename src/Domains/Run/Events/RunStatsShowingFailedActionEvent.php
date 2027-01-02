<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ShowRunStatsAction` threw after it announced
 * `RunStatsShowingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class RunStatsShowingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ?Model $viewer = null,
        public bool $withMessages = true,
    ) {}
}
