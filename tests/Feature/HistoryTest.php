<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\SearchTools;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Impex\ImpexServiceProvider;
use RefactorCircus\Impex\Mcp\ImpexServer;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\User;

/*
 * Impex's history is Keen's, served where Impex opts in (Keen 4): the
 * provider registers `GET /impex/history` (`impex.history.index`) with
 * `Keen::historyRoutes('impex')` in Impex's route group while
 * `impex.keen.history.routes` is on, and ImpexServer adds
 * `list-impex-history-tool` from `Keen::historyTools('impex')` while
 * `impex.keen.history.mcp` is on and Impex audits. Impex decides who may read
 * it, with the rule its provider hands to `Keen::authorizeHistory()`.
 */

function historyUser(string $email): User
{
    return User::forceCreate(['name' => 'Reader', 'email' => $email, 'password' => 'x']);
}

/**
 * The tool names in ImpexServer's tool search catalog, browsed with an empty
 * query.
 *
 * @return list<string>
 */
function impexCatalogToolNames(): array
{
    $search = (new ImpexServer(new FakeTransporter))->createContext()->tools()
        ->first(fn (Tool $tool): bool => $tool instanceof SearchTools);

    if (! $search instanceof SearchTools) {
        throw new RuntimeException('ImpexServer offers no search_tools entry point.');
    }

    /** @var array{tools: list<array{name: string}>} $found */
    $found = json_decode((string) $search->handle(new Request(['query' => '', 'limit' => 50]))->content(), true, 512, JSON_THROW_ON_ERROR);

    return array_column($found['tools'], 'name');
}

// ------------------------------------------------------------- the rule

describe('the history rule Impex registers with Keen', function (): void {
    beforeEach(function (): void {
        config()->set('impex.authorization.enabled', true);
        $this->permissions = FakePermissions::install();
    });

    it('is registered from the provider\'s boot, not the package definition', function (): void {
        $source = (string) file_get_contents((string) (new ReflectionClass(ImpexServiceProvider::class))->getFileName());

        expect(Keen::decidesHistory('impex'))->toBeTrue()
            ->and($source)->toContain("Keen::authorizeHistory('impex'")
            ->and($source)->not->toMatch('/->\s*authorizeHistory\s*\(/');
    });

    it('lets a user with impex.audit.view read the whole history', function (): void {
        $user = historyUser('auditor@example.test');
        $this->permissions->grant($user, 'impex.audit.view');

        expect(Keen::allowsHistory('impex', $user, null))->toBeTrue();
    });

    it('refuses the whole history to a user without impex.audit.view', function (): void {
        $user = historyUser('reader@example.test');
        $this->permissions->grant($user, 'impex.channels.view');

        expect(Keen::allowsHistory('impex', $user, null))->toBeFalse();
    });

    it('refuses a guest', function (): void {
        $channel = ChannelModel::factory()->create();

        expect(Keen::allowsHistory('impex', null, null))->toBeFalse()
            ->and(Keen::allowsHistory('impex', null, $channel))->toBeFalse()
            ->and(Keen::allowsHistory('impex', null, ChannelModel::class))->toBeFalse();
    });

    it('lets a user read one record\'s history with view on the record', function (): void {
        $user = historyUser('viewer@example.test');
        $channel = ChannelModel::factory()->create();

        expect(Keen::allowsHistory('impex', $user, $channel))->toBeFalse();

        $this->permissions->grant($user, 'impex.channels.view');

        expect(Keen::allowsHistory('impex', $user, $channel))->toBeTrue()
            ->and(Keen::allowsHistory('impex', $user, null))->toBeFalse();
    });

    it('lets a user read a deleted record\'s history with viewAny on its class', function (): void {
        $user = historyUser('lister@example.test');

        expect(Keen::allowsHistory('impex', $user, ChannelModel::class))->toBeFalse();

        // `impex.channels.create` grants viewAny on channels but not view on
        // any one of them.
        $this->permissions->grant($user, 'impex.channels.create');

        expect(Keen::allowsHistory('impex', $user, ChannelModel::class))->toBeTrue()
            ->and(Keen::allowsHistory('impex', $user, ChannelModel::factory()->create()))->toBeFalse();
    });
});

// -------------------------------------------------------------- the tool

it('declares 37 tools and no history tool of its own', function (): void {
    $names = array_map(fn (string $tool): string => app($tool)->name(), ImpexServer::TOOLS);

    expect(ImpexServer::TOOLS)->toHaveCount(37)
        ->and(is_dir(dirname(__DIR__, 2).'/src/Mcp/Tools'))->toBeFalse()
        ->and(array_filter($names, fn (string $name): bool => str_contains($name, 'history')))->toBe([]);
});

it('offers Keen\'s list-impex-history-tool while Impex audits, and not once auditing is off', function (): void {
    expect(impexCatalogToolNames())->toContain('list-impex-history-tool');

    config()->set('impex.audit.enabled', false);

    expect(impexCatalogToolNames())->not->toContain('list-impex-history-tool');
});

it('offers the history tool only while impex.keen.history.mcp is exactly true', function (mixed $flag): void {
    config()->set('impex.keen.history.mcp', $flag);

    expect(impexCatalogToolNames())->not->toContain('list-impex-history-tool');
})->with([false, 'true', 1, null]);

it('adds the history tool once however often the context is built', function (): void {
    $server = new ImpexServer(new FakeTransporter);

    $server->createContext();
    $search = $server->createContext()->tools()->first(fn (Tool $tool): bool => $tool instanceof SearchTools);

    /** @var array{tools: list<array{name: string}>} $found */
    $found = json_decode((string) $search->handle(new Request(['query' => 'history', 'limit' => 50]))->content(), true, 512, JSON_THROW_ON_ERROR);

    expect(array_count_values(array_column($found['tools'], 'name'))['list-impex-history-tool'] ?? 0)->toBe(1);
});

// ------------------------------------------------------------- the route

it('serves impex.history.index at /impex/history behind impex.routes.middleware', function (): void {
    $middleware = Route::getRoutes()->getByName('impex.history.index')?->gatherMiddleware();

    expect(Route::has('impex.history.index'))->toBeTrue()
        ->and(route('impex.history.index', absolute: false))->toBe('/impex/history')
        ->and(config('impex.routes.middleware'))->toBe(['api', 'auth:api']);

    foreach (['api', 'auth:api'] as $entry) {
        expect($middleware)->toContain($entry);
    }
});

it('registers the history route itself, and none while impex.keen.history.routes is off', function (bool $flag): void {
    config()->set('impex.keen.history.routes', $flag);
    Route::setRoutes(new RouteCollection);

    (fn () => $this->registerHistoryRoutes())->call(new ImpexServiceProvider(app()));
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('impex.history.index'))->toBe($flag);
})->with(['on' => true, 'off' => false]);

describe('the history route with authorization on', function (): void {
    beforeEach(function (): void {
        config()->set('queue.default', 'sync');
        config()->set('impex.outbound.guard', false);
        config()->set('impex.authorization.enabled', true);
        $this->permissions = FakePermissions::install();
    });

    it('answers a user with impex.audit.view the entry for a channel created through the API', function (): void {
        $user = historyUser('auditor@example.test');
        $this->permissions->grant($user, 'impex.channels.create')->grant($user, 'impex.audit.view');

        $this->actingAs($user, 'api')->postJson('/impex/channels', [
            'name' => 'audited-hook',
            'direction' => 'outbound',
            'transport' => 'http',
            'options' => ['url' => 'https://audited.test/hooks'],
        ])->assertCreated();

        $channel = ChannelModel::query()->where('name', 'audited-hook')->firstOrFail();

        /** @var list<array{source: string, action: string, subject: array{type: string, id: string}|null}> $entries */
        $entries = $this->actingAs($user, 'api')->getJson('/impex/history')
            ->assertOk()
            ->json('data');

        $created = array_values(array_filter($entries, fn (array $entry): bool => $entry['action'] === 'channel.created'));

        expect(array_unique(array_column($entries, 'source')))->toBe(['impex'])
            ->and($created)->toHaveCount(1)
            ->and($created[0]['subject']['type'] ?? null)->toBe($channel->getMorphClass())
            ->and($created[0]['subject']['id'] ?? null)->toBe((string) $channel->getKey());
    });

    it('answers 403 to a user without impex.audit.view', function (): void {
        $this->actingAs(historyUser('reader@example.test'), 'api')
            ->getJson('/impex/history')
            ->assertForbidden();
    });

    it('answers 401 to a guest', function (): void {
        $this->getJson('/impex/history')->assertUnauthorized();
    });

    it('answers 404 while impex.audit.enabled is off', function (): void {
        $user = historyUser('auditor@example.test');
        $this->permissions->grant($user, 'impex.audit.view');

        config()->set('impex.audit.enabled', false);

        $this->actingAs($user, 'api')->getJson('/impex/history')
            ->assertNotFound()
            ->assertJsonPath('message', 'Auditing is turned off for this package.');
    });
});
