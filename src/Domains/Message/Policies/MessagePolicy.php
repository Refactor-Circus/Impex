<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Models\RunOwnerModel;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * The ledger is read-only. `impex.messages.view` reads every message; without
 * it a message follows the run it belongs to, and one with no run — inbound
 * traffic not yet bound to a run — has no owner to ask.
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
        return $this->holds($user, 'impex.messages.view') || $this->allowsOnRun($user, 'view', $message->run);
    }
}
