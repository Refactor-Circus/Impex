<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Message\Data\ReplayMessageData;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ReplayMessageAction` threw after it announced
 * `MessageReplayingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class MessageReplayingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public MessageModel $message,
        public ReplayMessageData $data,
        public ?Model $actor = null,
    ) {}
}
