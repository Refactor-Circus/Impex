<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Laravel\Passport\Passport;
use RefactorCircus\Impex\Domains\Channel\ChannelServiceProvider;
use RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel;
use RefactorCircus\Impex\Domains\Message\MessageServiceProvider;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Models\RunOwnerModel;
use RefactorCircus\Impex\Domains\Run\RunServiceProvider;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Impex\Tests\Fixtures\Calls;
use RefactorCircus\Impex\Tests\Fixtures\LinearFlow;
use RefactorCircus\Impex\Tests\Fixtures\SignalFlow;
use Workbench\App\Models\User;

beforeEach(function (): void {
    Calls::reset();
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', [
        'linear' => LinearFlow::class,
        'signal' => SignalFlow::class,
    ]);
});

it('lists the registered flows with their effective schedule', function (): void {
    signInToApi();

    config()->set('impex.schedule', ['linear' => '0 * * * *']);

    $this->getJson('/impex/flows')
        ->assertOk()
        // Impex's own send flow, which can be paused like any other.
        ->assertJsonPath('data.0.slug', 'impex:send')
        ->assertJsonPath('data.1.slug', 'linear')
        ->assertJsonPath('data.1.enabled', true)
        ->assertJsonPath('data.1.schedule', '0 * * * *');
});

it('accepts a run and answers immediately rather than executing inline', function (): void {
    signInToApi();

    $this->postJson('/impex/flows/linear/runs', ['arguments' => [1]])
        // 202: the run is queued. A trigger endpoint must answer inside the
        // gateway's timeout however long the flow takes.
        ->assertStatus(202)
        ->assertJsonPath('data.flow', 'linear')
        ->assertJsonPath('data.status', 'completed');

    expect(RunModel::query()->count())->toBe(1);
});

it('returns the original run when an idempotency key is reused', function (): void {
    signInToApi();

    $payload = ['arguments' => [1], 'idempotency_key' => 'order-42'];

    $first = $this->postJson('/impex/flows/linear/runs', $payload)->assertStatus(202);
    $second = $this->postJson('/impex/flows/linear/runs', $payload)->assertStatus(202);

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(Calls::count('add-one'))->toBe(1);
});

it('refuses to run a flow disabled by a database override', function (): void {
    signInToApi();

    FlowOverrideModel::query()->create(['slug' => 'linear', 'enabled' => false]);

    $this->postJson('/impex/flows/linear/runs', ['arguments' => [1]])
        ->assertStatus(409)
        ->assertJsonPath('message', 'The flow [linear] is disabled. Re-enable it by removing or updating its row in impex_flows.');

    expect(RunModel::query()->count())->toBe(0);
});

it('validates run filters', function (): void {
    signInToApi();

    $this->getJson('/impex/runs?status=nonsense')
        ->assertStatus(422)
        ->assertJsonValidationErrors('status');
});

it('filters runs by status, flow, and tag', function (): void {
    signInToApi();

    app(Impex::class)->run('linear', [1], tags: ['tenant' => 'acme']);
    app(Impex::class)->run('signal');

    $this->getJson('/impex/runs?status=completed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.flow', 'linear');

    $this->getJson('/impex/runs?tag[tenant]=acme')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->getJson('/impex/runs?status=waiting')
        ->assertOk()
        ->assertJsonPath('data.0.flow', 'signal');
});

it('shows a run with its owners and step history', function (): void {
    signInToApi();

    $run = app(Impex::class)->run('linear', [1]);

    $this->getJson('/impex/runs/'.$run->getKey())
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonCount(2, 'data.steps')
        ->assertJsonPath('data.steps.0.sequence', 0)
        // Results are never inlined: a step result can be hundreds of
        // megabytes on the artifact disk.
        ->assertJsonPath('data.steps.0.has_result', true)
        ->assertJsonMissingPath('data.steps.0.result');
});

it('lists a run steps including the rollback phase', function (): void {
    signInToApi();

    $run = app(Impex::class)->run('linear', [1]);

    $this->getJson('/impex/runs/'.$run->getKey().'/steps')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->getJson('/impex/runs/'.$run->getKey().'/steps?phase=rollback')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('signals a waiting run over the API', function (): void {
    signInToApi();

    $run = app(Impex::class)->run('signal');

    expect($run->refresh()->status)->toBe(RunStatus::Waiting);

    $this->postJson('/impex/runs/'.$run->getKey().'/signals', [
        'name' => 'approval',
        'payload' => ['approved' => true],
    ])->assertStatus(202)->assertJsonPath('data.name', 'approval');

    expect($run->refresh()->status)->toBe(RunStatus::Completed);
});

it('cancels a run', function (): void {
    signInToApi();

    $run = app(Impex::class)->run('signal');

    $this->postJson('/impex/runs/'.$run->getKey().'/cancel', ['reason' => 'no longer needed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.error.message', 'no longer needed');
});

it('attaches and detaches run owners', function (): void {
    signInToApi();

    $run = app(Impex::class)->run('linear', [1]);
    $user = User::forceCreate(['name' => 'Jay', 'email' => 'jay@example.test', 'password' => 'x']);

    $created = $this->postJson('/impex/runs/'.$run->getKey().'/owners', [
        'owner_type' => $user->getMorphClass(),
        'owner_id' => (string) $user->getKey(),
        'role' => 'customer',
    ])->assertStatus(201);

    $this->getJson('/impex/runs/'.$run->getKey().'/owners')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.role', 'customer');

    // The morph triple is not addressable on its own, which is why owners
    // carry a surrogate key.
    $this->deleteJson('/impex/runs/'.$run->getKey().'/owners/'.$created->json('data.id'))
        ->assertStatus(204);

    expect(RunOwnerModel::query()->count())->toBe(0);
});

it('filters runs by owner', function (): void {
    signInToApi();

    $user = User::forceCreate(['name' => 'Jay', 'email' => 'jay@example.test', 'password' => 'x']);

    $mine = app(Impex::class)->run('linear', [1], owners: ['customer' => $user]);
    app(Impex::class)->run('linear', [2]);

    $this->getJson(sprintf(
        '/impex/runs?owner_type=%s&owner_id=%s',
        urlencode($user->getMorphClass()),
        $user->getKey(),
    ))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->getKey());
});

it('lists the ledger and a single message', function (): void {
    signInToApi();

    app(Impex::class)->record(channel: 'sftp-drop', endpoint: 'sftp://partner.test/out.csv', body: 'a,b');

    $this->getJson('/impex/messages')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.channel', 'sftp-drop')
        ->assertJsonPath('data.0.direction', 'outbound');

    $id = $this->getJson('/impex/messages')->json('data.0.id');

    $this->getJson('/impex/messages/'.$id)
        ->assertOk()
        ->assertJsonPath('data.body_preview', 'a,b');
});

it('lists channels without leaking their signing secrets', function (): void {
    signInToApi();

    config()->set('impex.channels', [
        'supplier-feed' => ['signing_secret' => 'shhh', 'flow' => 'linear'],
    ]);

    $response = $this->getJson('/impex/channels')->assertOk();

    expect($response->json('data.0'))->toBe([
        'id' => null,
        'name' => 'supplier-feed',
        'direction' => 'inbound',
        'transport' => 'http',
        'status' => 'active',
        'body_policy' => 'all',
        'verifies_signatures' => true,
        'flow' => 'linear',
        'flow_handler' => null,
        'retry' => null,
        'path' => null,
        'options' => [],
        'stored' => false,
        'owner_type' => null,
        'owner_id' => null,
    ]);

    expect($response->content())->not->toContain('shhh');
});

/**
 * Operator endpoints and inbound channel receive endpoints authenticate
 * differently — an operator token versus the channel's signing secret — so
 * they must not share a middleware stack. A host that gates the operator
 * surface behind a role would otherwise lock out every upstream sender.
 */
it('keeps the channel receive routes off the operator middleware stack', function (): void {
    // The keys may be set alike, so the stacks are told apart here by giving
    // them distinct values and re-registering the routes. Comparing each route
    // against config alone would pass even if the group split were removed.
    config()->set('impex.routes.middleware', ['api', 'operator-gate']);
    config()->set('impex.routes.channel_middleware', ['api', 'channel-stack']);

    $router = app('router');
    $router->setRoutes(new RouteCollection);

    // Each domain loads its own routes when it boots.
    (new MessageServiceProvider(app()))->boot();
    (new ChannelServiceProvider(app()))->boot();
    (new RunServiceProvider(app()))->boot();

    $router->getRoutes()->refreshNameLookups();
    $routes = $router->getRoutes();

    $receive = $routes->getByName('impex.channels.receive');
    $listing = $routes->getByName('impex.channels.index');
    $runs = $routes->getByName('impex.runs.index');

    // A host that gates the operator surface behind a role must not have that
    // gate land on the receive endpoint, or every upstream sender is locked
    // out of the surface built to receive them.
    expect($receive)->not->toBeNull()
        ->and($receive->middleware())->toBe(['api', 'channel-stack'])
        ->and($runs->middleware())->toBe(['api', 'operator-gate'])
        // The listing is an operator read of what boundaries exist, not
        // traffic across one, so it stays on the operator stack.
        ->and($listing->middleware())->toBe(['api', 'operator-gate']);
});

/*
 * The operator API signs in with Passport by default (Atrium 2.1's page holds
 * Passport's cookie); the channel receive and subscriber routes keep their own
 * authentication and stay off `auth:api`.
 */
it('puts the operator API behind the api guard by default', function (): void {
    $routes = app('router')->getRoutes();
    $routes->refreshNameLookups();

    expect($routes->getByName('impex.runs.index')?->gatherMiddleware())->toContain('auth:api');

    $this->getJson('/impex/runs')->assertUnauthorized();
    $this->actingAs(User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.test', 'password' => 'x']), 'web')
        ->getJson('/impex/runs')
        ->assertUnauthorized();
});

it('lets a Passport-authenticated user call the operator API', function (): void {
    Passport::actingAs(User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.test', 'password' => 'x']));

    $this->getJson('/impex/runs')->assertOk();
});

it('keeps the channel receive and subscriber routes off the api guard', function (): void {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'impex.channels.receive')
            || str_starts_with($route->uri(), 'impex/subscriber/'));

    expect($routes)->not->toBeEmpty();

    $routes->each(fn (Route $route) => expect($route->gatherMiddleware())->not->toContain('auth:api'));
});
