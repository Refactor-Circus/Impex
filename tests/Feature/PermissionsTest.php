<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use RefactorCircus\Impex\Domains\Artifact\Models\ArtifactModel;
use RefactorCircus\Impex\Domains\Batch\Models\BatchModel;
use RefactorCircus\Impex\Domains\Channel\Mcp\Tools\ListChannelsTool;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Mcp\Tools\ListRunsTool;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Signal\Models\SignalModel;
use RefactorCircus\Impex\Domains\Subscription\Mcp\Tools\ListStreamsTool;
use RefactorCircus\Impex\Domains\Subscription\Models\DeliveryModel;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;
use RefactorCircus\Impex\Support\Authorization\ImpexAbilities;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\User;

beforeEach(function (): void {
    config()->set('impex.authorization.enabled', true);

    $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'x']);
    $this->user = User::forceCreate(['name' => 'User', 'email' => 'user@example.test', 'password' => 'x']);
    $this->permissions = FakePermissions::install();
});

/**
 * Grant the test's user one ability.
 */
function grantUser(string $ability): void
{
    test()->permissions->grant(test()->user, $ability);
}

it('defines every Impex ability with a description and its default roles', function (): void {
    $defined = array_filter(
        app(Abilities::class)->all(),
        fn (string $ability): bool => str_starts_with($ability, 'impex.'),
        ARRAY_FILTER_USE_KEY,
    );

    expect(array_keys($defined))->toEqualCanonicalizing(array_keys(ImpexAbilities::ABILITIES));

    foreach ($defined as $ability => ['description' => $description, 'grantTo' => $grantTo]) {
        expect($ability)->toMatch('/^impex\.[a-z]+(-[a-z]+)*\.[a-z]+(-[a-z]+)*$/')
            ->and($description)->toBe(ImpexAbilities::ABILITIES[$ability])->not->toBe('')
            ->and($grantTo)->toBe(match ($ability) {
                'impex.flows.view' => ['admin', 'member'],
                // Replaying a message that succeeded sends it twice: no role
                // holds it until an application grants it.
                'impex.messages.replay-any' => [],
                default => ['admin'],
            });
    }
});

it('defines nothing twice when the provider boots again', function (): void {
    ImpexAbilities::define(app(Abilities::class));

    expect(app(Abilities::class)->has('impex.runs.view'))->toBeTrue();
});

it('lets a run\'s owner act on it with no ability, and anyone else only with one', function (): void {
    $run = RunModel::factory()->create();
    $run->owners()->create(['owner_type' => $this->owner->getMorphClass(), 'owner_id' => (string) $this->owner->getKey(), 'role' => 'user']);

    foreach (['view', 'cancel', 'retry', 'signal', 'share'] as $action) {
        expect($this->owner->can($action, $run))->toBeTrue()
            ->and($this->user->can($action, $run))->toBeFalse();

        grantUser('impex.runs.'.$action);

        expect($this->user->can($action, $run))->toBeTrue();
    }

    // Children follow the run.
    expect($this->user->can('create', [SignalModel::class, $run]))->toBeTrue();
});

it('needs impex.runs.start to start a flow, and an ability or a run to list runs', function (): void {
    expect($this->user->can('create', [RunModel::class, 'linear']))->toBeFalse()
        ->and($this->user->can('viewAny', RunModel::class))->toBeFalse();

    $run = RunModel::factory()->create();
    $run->owners()->create(['owner_type' => $this->owner->getMorphClass(), 'owner_id' => (string) $this->owner->getKey(), 'role' => 'user']);

    expect($this->owner->can('viewAny', RunModel::class))->toBeTrue();

    grantUser('impex.runs.start');

    expect($this->user->can('create', [RunModel::class, 'linear']))->toBeTrue()
        ->and($this->user->can('viewAny', RunModel::class))->toBeTrue();
});

it('lists every run to a holder of impex.runs.view and only their own to an owner', function (): void {
    $mine = RunModel::factory()->create();
    $mine->owners()->create(['owner_type' => $this->owner->getMorphClass(), 'owner_id' => (string) $this->owner->getKey(), 'role' => 'user']);
    RunModel::factory()->create();

    $this->actingAs($this->owner)->getJson('/impex/runs')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->user)->getJson('/impex/runs')->assertForbidden();

    grantUser('impex.runs.view');

    $this->actingAs($this->user)->getJson('/impex/runs')->assertOk()->assertJsonCount(2, 'data');
    mcpTool(ListRunsTool::class)->assertOk()->assertStructuredContent(fn ($json) => $json->has('data', 2)->etc());
});

it('reads batches, messages and artifacts of another\'s run only with their abilities', function (): void {
    $run = RunModel::factory()->create();
    $batch = BatchModel::query()->forceCreate(['run_id' => $run->id, 'step_id' => (string) Str::ulid(), 'source' => 'rows', 'action' => 'import']);
    $message = MessageModel::factory()->create(['run_id' => $run->id]);
    $orphan = MessageModel::factory()->create();
    $artifact = ArtifactModel::factory()->create(['run_id' => $run->id]);

    expect($this->user->can('view', $batch))->toBeFalse()
        ->and($this->user->can('viewAny', [BatchModel::class, $run]))->toBeFalse()
        ->and($this->user->can('view', $message))->toBeFalse()
        ->and($this->user->can('view', $orphan))->toBeFalse()
        ->and($this->user->can('viewAny', MessageModel::class))->toBeFalse()
        ->and($this->user->can('view', $artifact))->toBeFalse();

    grantUser('impex.batches.view');
    grantUser('impex.messages.view');
    grantUser('impex.artifacts.view');

    expect($this->user->can('view', $batch))->toBeTrue()
        ->and($this->user->can('viewAny', [BatchModel::class, $run]))->toBeTrue()
        ->and($this->user->can('view', $message))->toBeTrue()
        ->and($this->user->can('view', $orphan))->toBeTrue()
        ->and($this->user->can('viewAny', MessageModel::class))->toBeTrue()
        ->and($this->user->can('view', $artifact))->toBeTrue();

    $this->actingAs($this->user)->getJson('/impex/messages')->assertOk()->assertJsonCount(2, 'data');
});

it('needs impex.flows.view to read the flow catalogue', function (): void {
    expect($this->user->can('viewAny', FlowOverrideModel::class))->toBeFalse();
    $this->actingAs($this->user)->getJson('/impex/flows')->assertForbidden();

    grantUser('impex.flows.view');

    expect($this->user->can('viewAny', FlowOverrideModel::class))->toBeTrue()
        ->and($this->user->can('view', FlowOverrideModel::class))->toBeTrue();
    $this->actingAs($this->user)->getJson('/impex/flows')->assertOk();
});

it('lets a channel\'s owner manage it, and anyone else only with the channel abilities', function (): void {
    config()->set('impex.channels', ['ops-hook' => ['direction' => 'outbound', 'transport' => 'http', 'options' => ['url' => 'https://ops.test']]]);

    $channel = ChannelModel::factory()->create(['owner_type' => $this->owner->getMorphClass(), 'owner_id' => (string) $this->owner->getKey()]);

    foreach (['view', 'update', 'delete'] as $action) {
        expect($this->owner->can($action, $channel))->toBeTrue()
            ->and($this->user->can($action, $channel))->toBeFalse();
    }

    expect($this->user->can('create', ChannelModel::class))->toBeFalse()
        ->and($this->user->can('viewAny', ChannelModel::class))->toBeFalse()
        ->and($this->user->can('viewConfigured', ChannelModel::class))->toBeFalse()
        ->and($this->owner->can('viewAny', ChannelModel::class))->toBeTrue();

    $this->actingAs($this->owner)->getJson('/impex/channels/ops-hook')->assertForbidden();
    $this->actingAs($this->owner)->getJson('/impex/channels')->assertOk()->assertJsonCount(1, 'data');

    foreach (['view', 'create', 'update', 'delete'] as $action) {
        grantUser('impex.channels.'.$action);
    }

    foreach (['view', 'update', 'delete'] as $action) {
        expect($this->user->can($action, $channel))->toBeTrue();
    }

    expect($this->user->can('create', ChannelModel::class))->toBeTrue()
        ->and($this->user->can('viewConfigured', ChannelModel::class))->toBeTrue();

    $this->actingAs($this->user)->getJson('/impex/channels/ops-hook')->assertOk();
    $this->actingAs($this->user)->getJson('/impex/channels')->assertOk()->assertJsonCount(2, 'data');
    mcpTool(ListChannelsTool::class)->assertOk()->assertSee('ops-hook');
});

it('lets a subscriber\'s owner manage it, and anyone else only with the subscriber abilities', function (): void {
    $subscriber = SubscriberModel::factory()->create(['owner_type' => $this->owner->getMorphClass(), 'owner_id' => (string) $this->owner->getKey()]);

    foreach (['view', 'update', 'delete'] as $action) {
        expect($this->owner->can($action, $subscriber))->toBeTrue()
            ->and($this->user->can($action, $subscriber))->toBeFalse();
    }

    expect($this->user->can('create', SubscriberModel::class))->toBeFalse()
        ->and($this->user->can('viewAny', SubscriberModel::class))->toBeFalse()
        ->and($this->owner->can('viewAny', SubscriberModel::class))->toBeTrue();

    foreach (['view', 'create', 'update', 'delete'] as $action) {
        grantUser('impex.subscribers.'.$action);
    }

    foreach (['view', 'update', 'delete'] as $action) {
        expect($this->user->can($action, $subscriber))->toBeTrue();
    }

    expect($this->user->can('create', SubscriberModel::class))->toBeTrue()
        ->and($this->user->can('viewAny', SubscriberModel::class))->toBeTrue();
});

it('lets a subscription follow its subscriber, or the subscription abilities', function (): void {
    $subscriber = SubscriberModel::factory()->create(['owner_type' => $this->owner->getMorphClass(), 'owner_id' => (string) $this->owner->getKey()]);
    $subscription = SubscriptionModel::factory()->create(['subscriber_id' => $subscriber->id]);

    foreach (['view', 'update', 'delete', 'export'] as $action) {
        expect($this->owner->can($action, $subscription))->toBeTrue()
            ->and($this->user->can($action, $subscription))->toBeFalse();
    }

    expect($this->owner->can('create', [SubscriptionModel::class, $subscriber]))->toBeTrue()
        ->and($this->user->can('create', [SubscriptionModel::class, $subscriber]))->toBeFalse()
        ->and($this->user->can('viewAny', SubscriptionModel::class))->toBeFalse()
        ->and($this->owner->can('viewAny', [DeliveryModel::class, $subscription]))->toBeTrue()
        ->and($this->user->can('viewAny', [DeliveryModel::class, $subscription]))->toBeFalse();

    foreach (['view', 'create', 'update', 'delete', 'export'] as $action) {
        grantUser('impex.subscriptions.'.$action);
    }

    foreach (['view', 'update', 'delete', 'export'] as $action) {
        expect($this->user->can($action, $subscription))->toBeTrue();
    }

    expect($this->user->can('create', [SubscriptionModel::class, $subscriber]))->toBeTrue()
        ->and($this->user->can('viewAny', SubscriptionModel::class))->toBeTrue()
        ->and($this->user->can('viewAny', [DeliveryModel::class, $subscription]))->toBeTrue();

    $other = SubscriptionModel::factory()->create();
    $stranger = User::forceCreate(['name' => 'Stranger', 'email' => 'stranger@example.test', 'password' => 'x']);
    $this->permissions->grant($stranger, 'impex.deliveries.view');

    expect($stranger->can('viewAny', [DeliveryModel::class, $other]))->toBeTrue()
        ->and($stranger->can('view', $other))->toBeFalse();
});

it('needs impex.streams.view to list streams on the operator API and over MCP', function (): void {
    $this->actingAs($this->user, 'api')->getJson('/impex/streams')->assertForbidden();
    mcpTool(ListStreamsTool::class)->assertHasErrors(['Unauthorized.']);

    grantUser('impex.streams.view');

    $this->actingAs($this->user, 'api')->getJson('/impex/streams')->assertOk();
    mcpTool(ListStreamsTool::class)->assertOk();
});

it('needs impex.audit.view for the whole history, and view on a record for its own', function (): void {
    $run = RunModel::factory()->create();
    $run->owners()->create(['owner_type' => $this->owner->getMorphClass(), 'owner_id' => (string) $this->owner->getKey(), 'role' => 'user']);
    $query = '?subject_type='.$run->getMorphClass().'&subject_id='.$run->id;

    // Past authorization, the route answers that no audit log is installed.
    $this->actingAs($this->user)->getJson('/impex/history')->assertForbidden();
    $this->actingAs($this->owner)->getJson('/impex/history')->assertForbidden();
    $this->actingAs($this->owner)->getJson('/impex/history'.$query)->assertNotFound();
    $this->actingAs($this->user)->getJson('/impex/history'.$query)->assertForbidden();

    grantUser('impex.audit.view');

    $this->actingAs($this->user)->getJson('/impex/history')->assertNotFound();
});
