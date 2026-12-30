# Ownership

**No user, team, or customer tables ship with this package.** The host
application decides what those are, and the hierarchy between them lives there.
A run's owners are polymorphic, with a role.

```php
Impex::run('extract-products', [$query], owners: [
    'customer' => $customer,
    'team' => $team,
    'user' => $user,
]);
```

```php
Impex::addOwner($run, $customer, 'customer');
```

The role is free-form — `customer`, `team`, `user`, `viewer`, or anything your
domain calls it.

## Querying

```php
RunModel::query()->whereOwnedBy($customer)->active()->get();
RunModel::query()->whereOwnedBy($user, 'user')->get();          // restricted to a role
RunModel::query()->whereOwnedByAny([$team, $user])->get();
```

## Your model

```php
namespace App\Models;

use RefactorCircus\Impex\Domains\Run\Models\RunModel;

class Customer extends Model
{
    public function impexRuns()
    {
        return RunModel::query()->whereOwnedBy($this);
    }
}
```

## Hierarchies

Your customers have teams and your teams have users. Impex does not know that,
and should not — the moment it does, it has your schema baked in. Instead the
expansion is yours:

```php
namespace App\Impex;

final class OwnerScope
{
    /**
     * Every model whose runs this customer should be able to see.
     *
     * @return array<int, \Illuminate\Database\Eloquent\Model>
     */
    public function expand(Customer $customer): array
    {
        return [
            $customer,
            ...$customer->teams,
            ...$customer->teams->flatMap->users,
        ];
    }
}
```

```php
RunModel::query()->whereOwnedByAny(app(OwnerScope::class)->expand($customer))->get();
```

## Authorizing the API

Impex registers a policy for each of its models from `impex.policies`, and the
JSON API and MCP tools check every call against them. This is on by default;
turn it off only for a trusted operator surface, where the route middleware is
the only check. Off, every signed-in caller passes Impex's ability checks and
may do everything:

```php
// config/impex.php (or IMPEX_AUTHORIZATION_ENABLED=false)
'authorization' => [
    'enabled' => false,
],
```

A published v2.0 config whose `authorization` is a plain boolean is still read.

With it on, every call acts as the authenticated user:

- A guest is refused (`401` over HTTP, `Unauthorized.` over MCP).
- `GET impex/runs` and `list-runs-tool` return only the runs the user owns, in any
  role; `GET impex/messages` and `list-messages-tool` only the messages of those
  runs, unless the user holds `impex.runs.view` (or `impex.messages.view`),
  which lists every one. Your own `owner_type`/`owner_id` filters narrow that
  further.
- Ownership is an allow of its own; everyone else needs one of the `impex.*`
  abilities in the README's [Permissions](../README.md#permissions) table,
  answered by the installed role store (Guardian) or, without one, your Gate.
- Starting a flow attaches the user to the new run in the `owner` role. A
  reused idempotency key that names someone else's run is refused.
- Every other call is checked against the policy of the model it touches.

### The bundled policies

```php
'policies' => [
    RunModel::class => \RefactorCircus\Impex\Domains\Run\Policies\RunPolicy::class,
    RunStepModel::class => \RefactorCircus\Impex\Domains\Run\Policies\RunStepPolicy::class,
    RunOwnerModel::class => \RefactorCircus\Impex\Domains\Run\Policies\RunOwnerPolicy::class,
    SignalModel::class => \RefactorCircus\Impex\Domains\Signal\Policies\SignalPolicy::class,
    TimerModel::class => \RefactorCircus\Impex\Domains\Signal\Policies\TimerPolicy::class,
    BatchModel::class => \RefactorCircus\Impex\Domains\Batch\Policies\BatchPolicy::class,
    BatchItemModel::class => \RefactorCircus\Impex\Domains\Batch\Policies\BatchItemPolicy::class,
    MessageModel::class => \RefactorCircus\Impex\Domains\Message\Policies\MessagePolicy::class,
    ChannelModel::class => \RefactorCircus\Impex\Domains\Channel\Policies\ChannelPolicy::class,
    SubscriberModel::class => \RefactorCircus\Impex\Domains\Subscription\Policies\SubscriberPolicy::class,
    SubscriptionModel::class => \RefactorCircus\Impex\Domains\Subscription\Policies\SubscriptionPolicy::class,
    DeliveryModel::class => \RefactorCircus\Impex\Domains\Subscription\Policies\DeliveryPolicy::class,
    ArtifactModel::class => \RefactorCircus\Impex\Domains\Artifact\Policies\ArtifactPolicy::class,
    FlowOverrideModel::class => \RefactorCircus\Impex\Domains\Flow\Policies\FlowOverridePolicy::class,
],
```

- **`RunPolicy`**: a run's owners — any model attached to it, in any role — may
  do anything with it, including any ability your application invents. Anyone
  else needs `impex.runs.view`, `.cancel`, `.retry`, `.signal` or `.share`,
  which allow it on every run. `create` needs `impex.runs.start` and receives
  the flow slug, so your policy can limit which flows a user may start.
  `viewAny` passes with `impex.runs.view`, `impex.runs.start`, or for a user
  who owns a run. `viewSettings` (the settings summary) needs
  `impex.settings.view`.
- **`RunStepPolicy`**, **`TimerPolicy`**: reading needs `view` on the run. They
  are engine state, so no ability changes them.
- **`BatchPolicy`**: reading needs `view` on the run, or `impex.batches.view`.
- **`BatchItemPolicy`**: reading needs `view` on the batch.
- **`RunOwnerPolicy`**: listing owners needs `view` on the run. Attaching or
  detaching one needs `share`.
- **`SignalPolicy`**: reading needs `view` on the run; delivering one needs
  `signal`.
- **`MessagePolicy`**: a message follows the run that caused it and the run
  it started, or `impex.messages.view` reads every one. One with neither has no owner, so only that ability (or
  authorization off) reads it.
- **`ArtifactPolicy`**: reading needs `view` on the artifact's run, or
  `impex.artifacts.view`.
- **`FlowOverridePolicy`**: reading the flow catalogue needs `impex.flows.view`.
  Impex's API offers no call that changes a flow; edit its `impex_flows` row
  from your own code.

The child policies ask the Gate about the run, so they follow whichever run
policy is registered.

### What each call checks

| HTTP | MCP tool | Ability |
|---|---|---|
| `GET flows` | `list-flows-tool` | `viewAny` on `FlowOverrideModel` |
| `POST flows/{flow}/runs` | `run-flow-tool` | `create` on `RunModel`, with the slug |
| `GET runs` | `list-runs-tool` | `viewAny` on `RunModel` |
| `GET stats` | none | `viewAny` on `RunModel`; its `messages` block also needs `viewAny` on `MessageModel`, and is `null` without it |
| `GET search` | none | `viewAny` on `RunModel` |
| `GET settings-summary` | none | `viewSettings` on `RunModel` (`impex.settings.view`) |
| `GET runs/{run}` | `show-run-tool` | `view` on the run |
| `POST runs/{run}/cancel` | `cancel-run-tool` | `cancel` on the run |
| `POST runs/{run}/retry` | `retry-run-tool` | `retry` on the run |
| `GET runs/{run}/steps` | `list-run-steps-tool` | `viewAny` on `RunStepModel`, with the run |
| `POST runs/{run}/signals` | `signal-run-tool` | `create` on `SignalModel`, with the run |
| `GET runs/{run}/owners` | `list-run-owners-tool` | `viewAny` on `RunOwnerModel`, with the run |
| `POST runs/{run}/owners` | `attach-run-owner-tool` | `create` on `RunOwnerModel`, with the run |
| `DELETE runs/{run}/owners/{owner}` | `detach-run-owner-tool` | `delete` on the owner record |
| `GET messages` | `list-messages-tool` | `viewAny` on `MessageModel` |
| `GET messages/{message}` | `show-message-tool` | `view` on the message |
| `GET messages/{message}/body` | `show-message-body-tool` | `view` on the message |
| `POST messages/{message}/replay` | `replay-message-tool` | `replay` on the message: `impex.messages.replay` for a failed one, `impex.messages.replay-any` for any. Ownership of its run does not allow it |
| `GET channels` | `list-channels-tool` | `viewAny` on `ChannelModel`; lists every channel with `impex.channels.view`, otherwise the user's own |
| `GET channels/{name}` | `show-channel-tool` | `view` on a stored channel; `viewConfigured` on `ChannelModel` (`impex.channels.view`) for a configured one |
| `POST channels` | `create-channel-tool` | `create` on `ChannelModel`; the user owns the new channel |
| `PATCH channels/{channel}` | `update-channel-tool` | `update` on the channel |
| `DELETE channels/{channel}` | `delete-channel-tool` | `delete` on the channel |
| `POST channels/{channel}/rotate-secret` | `rotate-channel-secret-tool` | `update` on the channel |
| `GET streams` | `list-streams-tool` | `viewStreams` on `SubscriptionModel` (`impex.streams.view`) |
| `GET subscribers` | `list-subscribers-tool` | `viewAny` on `SubscriberModel`; lists every subscriber with `impex.subscribers.view`, otherwise the user's own |
| `POST subscribers` | `create-subscriber-tool` | `create` on `SubscriberModel`; the user owns the new subscriber |
| `GET`, `PATCH`, `DELETE subscribers/{subscriber}` | `show-`, `update-`, `delete-subscriber-tool` | `view`, `update`, `delete` on the subscriber |
| `POST subscribers/{subscriber}/subscriptions` | `create-subscription-tool` | `create` on `SubscriptionModel`, with the subscriber |
| `GET subscriptions` | `list-subscriptions-tool` | `viewAny` on `SubscriptionModel`; lists every subscription with `impex.subscriptions.view`, otherwise those of the user's subscribers |
| `GET subscriptions/{subscription}`, `…/events` | `show-subscription-tool`, `list-subscription-events-tool` | `view` on the subscription |
| `GET subscriptions/{subscription}/deliveries` | `list-deliveries-tool` | `viewAny` on `DeliveryModel`, with the subscription |
| `PATCH`, `ping`, `rotate-secret`, `subjects` | `update-subscription-tool`, `ping-subscription-tool`, `update-subscription-subjects-tool` | `update` on the subscription |
| `POST subscriptions/{subscription}/export` | `export-subscription-tool` | `export` on the subscription |
| `DELETE subscriptions/{subscription}` | `delete-subscription-tool` | `delete` on the subscription |

`ChannelPolicy` lets a stored channel's owner read, change or delete it; the
`impex.channels.*` abilities allow the same on every channel, the
application's own (configured, or stored with no owner) included.
`SubscriberPolicy` gives a subscriber to the user who created it (or the
`impex.subscribers.*` abilities), and `SubscriptionPolicy` and `DeliveryPolicy`
follow the subscriber through the Gate, or their own `impex.subscriptions.*`
and `impex.deliveries.view`. The subscriber API under `impex/subscriber` never reaches these policies:
it authenticates the subscriber itself and scopes every call to its own
subscriptions.

**The inbound channel endpoints are never user-authorized.** `POST
channels/{channel}` authenticates each request with the channel's signing
secret: an upstream has no user, so a policy there would lock out the senders
the endpoint exists to receive.

A dashboard such as Atrium 2.1 calls this API, so it asks the same policies and
sees only what the signed-in user may. To give operators every run, grant them
`impex.runs.view` (and `impex.messages.view` for the ledger). See [Dashboard](11-dashboard.md#who-sees-what).

### Replacing a policy

- **Per ability:** extend a bundled policy and override the method for that
  ability. Point its model at your class in `impex.policies`.
- **Whole policy:** point the model at your own class:

  ```php
  'policies' => [
      RunModel::class => App\Policies\RunPolicy::class,
      // ...
  ],
  ```

A customer that should see every run its teams own is a `RunPolicy` whose
`view` expands the user the way the `OwnerScope` above does. Listings are
scoped to direct ownership, so pair it with an `owner_type`/`owner_id` filter
or your own endpoint.

## Over the API

```
GET    impex/runs?owner_type=App%5CModels%5CCustomer&owner_id=42
GET    impex/runs/{run}/owners
POST   impex/runs/{run}/owners      { "owner_type": "...", "owner_id": "42", "role": "customer" }
DELETE impex/runs/{run}/owners/{owner}
```

`{owner}` is the **owner record id**, from the index endpoint — not the model's
key. The morph triple is not addressable on its own, which is why the pivot
carries a surrogate key.
