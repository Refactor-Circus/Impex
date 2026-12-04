<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Impex\Support\Policies\Policy;

/**
 * A stored channel belongs to whoever created it, who manages it with no
 * ability. The `impex.channels.*` abilities allow the same on every channel,
 * including the application's own: the ones in config and stored ones with
 * no owner.
 */
class ChannelPolicy extends Policy
{
    /**
     * Every channel with `impex.channels.view`; otherwise only the user's
     * own, for a user who owns some or may create them.
     */
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'impex.channels.view')
            || $this->holds($user, 'impex.channels.create')
            || $this->ownsAny($user, ChannelModel::class);
    }

    public function view(Model $user, ChannelModel $channel): bool
    {
        return $channel->isOwnedBy($user) || $this->holds($user, 'impex.channels.view');
    }

    /**
     * A channel from config, which has no model and no owner.
     */
    public function viewConfigured(Model $user): bool
    {
        return $this->holds($user, 'impex.channels.view');
    }

    public function create(Model $user): bool
    {
        return $this->holds($user, 'impex.channels.create');
    }

    /**
     * Editing the channel or rotating its signing secret.
     */
    public function update(Model $user, ChannelModel $channel): bool
    {
        return $channel->isOwnedBy($user) || $this->holds($user, 'impex.channels.update');
    }

    public function delete(Model $user, ChannelModel $channel): bool
    {
        return $channel->isOwnedBy($user) || $this->holds($user, 'impex.channels.delete');
    }
}
