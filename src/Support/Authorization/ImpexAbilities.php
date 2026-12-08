<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Support\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;

/**
 * The abilities Impex's policies check, declared in Keystone's `Abilities`
 * registry from `ImpexServiceProvider::boot()`, so a role store can list and
 * grant them.
 *
 * Impex has no organization or team of its own, so every ability is checked
 * globally (no scope). Ownership stays an extra allow on top: a run's owners
 * may do anything with it, and whoever created a channel or subscriber may
 * manage it, without any of these. An ability lets its holder do the same
 * to every record, and lists every record rather than only their own.
 *
 * `grantTo` names the default roles a role store may seed: `admin` gets every
 * ability but one (Impex has no purge, no install-wide setting it changes
 * and no token it issues); `member` gets the flow catalogue, the one thing
 * an ordinary user browses. Members still see and act on the runs, channels
 * and subscribers they own. Nobody is granted `impex.messages.replay-any` by
 * default: replaying a message that succeeded sends it twice, so an
 * application grants it on purpose.
 */
final class ImpexAbilities
{
    /**
     * Every ability Impex declares, with its description.
     *
     * @var array<string, string>
     */
    public const array ABILITIES = [
        'impex.runs.view' => 'View and list every run, with its steps, owners, signals and timers.',
        'impex.runs.start' => 'Start flow runs, and list the runs they start.',
        'impex.runs.signal' => 'Send a signal to any run.',
        'impex.runs.cancel' => 'Cancel any run.',
        'impex.runs.retry' => 'Retry any failed run.',
        'impex.runs.share' => "Attach and detach any run's owners.",
        'impex.batches.view' => 'View every batch and its items.',
        'impex.messages.view' => 'View and list every ledger message, those bound to no run included, with its full body.',
        'impex.messages.replay' => 'Replay a failed ledger message, unchanged or with an edited body.',
        'impex.messages.replay-any' => 'Replay any ledger message, a successful one included, unchanged or with an edited body.',
        'impex.artifacts.view' => 'View every stored artifact.',
        'impex.flows.view' => 'View the flow catalogue and its overrides.',
        'impex.channels.view' => 'View and list every channel, the configured ones included.',
        'impex.channels.create' => 'Create channels at runtime.',
        'impex.channels.update' => 'Edit any stored channel and rotate its signing secret.',
        'impex.channels.delete' => 'Delete any stored channel.',
        'impex.streams.view' => 'List the streams subscribers can follow.',
        'impex.subscribers.view' => 'View and list every subscriber.',
        'impex.subscribers.create' => 'Register subscribers.',
        'impex.subscribers.update' => 'Edit any subscriber.',
        'impex.subscribers.delete' => 'Delete any subscriber.',
        'impex.subscriptions.view' => 'View and list every subscription, with its feed.',
        'impex.subscriptions.create' => 'Create a subscription for any subscriber.',
        'impex.subscriptions.update' => 'Edit, ping and rotate the secret of any subscription, and change its subjects.',
        'impex.subscriptions.delete' => 'Delete any subscription.',
        'impex.subscriptions.export' => 'Export any subscription in full.',
        'impex.deliveries.view' => "View every subscription's deliveries.",
        'impex.settings.view' => "Read the engine's retention, limits and artifact settings.",
        'impex.audit.view' => "Read Impex's whole history in the audit log.",
    ];

    /**
     * What the default `member` role holds.
     *
     * @var array<int, string>
     */
    private const array FOR_MEMBER = ['impex.flows.view'];

    /**
     * What no default role holds.
     *
     * @var array<int, string>
     */
    private const array FOR_NOBODY = ['impex.messages.replay-any'];

    /**
     * Define every ability not defined yet: a provider booted twice (tests)
     * defines nothing twice.
     */
    public static function define(Abilities $abilities): void
    {
        foreach (self::ABILITIES as $ability => $description) {
            if (! $abilities->has($ability)) {
                $abilities->define($ability, $description, self::grantTo($ability));
            }
        }
    }

    /**
     * The default roles an ability is granted to.
     *
     * @return array<int, string>
     */
    public static function grantTo(string $ability): array
    {
        return match (true) {
            in_array($ability, self::FOR_NOBODY, true) => [],
            in_array($ability, self::FOR_MEMBER, true) => ['admin', 'member'],
            default => ['admin'],
        };
    }

    /**
     * Who a listing is limited to: nobody (every record) when the actor
     * holds the ability that lets them view every record, or when there is
     * no actor because authorization is off; otherwise the actor, who sees
     * only their own.
     */
    public static function viewer(?Model $actor, string $ability): ?Model
    {
        if (! $actor instanceof Authenticatable) {
            return $actor;
        }

        return app(Permissions::class)->allows($actor, $ability) ? null : $actor;
    }
}
