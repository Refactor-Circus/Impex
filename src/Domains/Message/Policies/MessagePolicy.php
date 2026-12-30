<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Models\RunOwnerModel;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * The ledger is write-once. `impex.messages.view` reads every message, its
 * full body included; without it a message follows the run that caused it
 * and the run it started, and one with neither has no owner to ask.
 *
 * Replaying writes a new message and never changes the original:
 * `impex.messages.replay` replays a failed message, `impex.messages.replay-any`
 * any message. Neither follows the run, because a replay reaches past it -
 * an inbound one starts a new run, an outbound one calls the upstream again.
 */
class MessagePolicy extends Policy
{
    /**
     * Every message with `impex.messages.view`; otherwise only those of the
     * user's own runs, for a user who owns some.
     */
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'impex.messages.view') || $this->ownsAny($user, RunOwnerModel::class);
    }

    public function view(Model $user, MessageModel $message): bool
    {
        return $this->holds($user, 'impex.messages.view') || $this->allowsOnRun($user, 'view', $message->run)
            || $this->allowsOnRun($user, 'view', $message->startedRun);
    }

    /**
     * Replaying the message, unchanged or edited: a failed one with
     * `impex.messages.replay`, any one with `impex.messages.replay-any`.
     */
    public function replay(Model $user, MessageModel $message): bool
    {
        return $this->holds($user, 'impex.messages.replay-any')
            || ($message->failed() && $this->holds($user, 'impex.messages.replay'));
    }
}
