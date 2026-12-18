<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Http\Middleware\CheckToken;
use RefactorCircus\Impex\ImpexServiceProvider;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\ConfigShape;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\User;

function impexConfigPath(): string
{
    return dirname(__DIR__, 2).'/config/impex.php';
}

/**
 * The shipped config as it reads under the given APP_ENV.
 *
 * @return array<string, mixed>
 */
function impexConfigUnder(string $environment): array
{
    $previous = [$_SERVER['APP_ENV'] ?? null, $_ENV['APP_ENV'] ?? null, getenv('APP_ENV')];

    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $environment;
    putenv('APP_ENV='.$environment);

    try {
        /** @var array<string, mixed> */
        return require impexConfigPath();
    } finally {
        [$server, $env, $putenv] = $previous;

        if ($server === null) {
            unset($_SERVER['APP_ENV']);
        } else {
            $_SERVER['APP_ENV'] = $server;
        }

        if ($env === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $env;
        }

        putenv($putenv === false ? 'APP_ENV' : 'APP_ENV='.$putenv);
    }
}

it('follows the suite config pattern', function (): void {
    ConfigShape::assertFollowsSuitePattern('impex', impexConfigPath());
});

it('ships the JSON API, web MCP and authorization on, behind Passport, and keeps its own route stacks', function (): void {
    /** @var array{routes: array{enabled: bool, middleware: list<string>, channel_middleware: list<string>, subscriber_middleware: list<string>}, mcp: array{web: array{enabled: bool, middleware: list<string>}, local: array{enabled: bool}}, authorization: array{enabled: bool}} $config */
    $config = impexConfigUnder('production');

    expect($config['routes']['enabled'])->toBeTrue()
        ->and($config['routes']['middleware'])->toBe(['api', 'auth:api'])
        ->and($config['routes']['channel_middleware'])->toBe(['api'])
        ->and($config['routes']['subscriber_middleware'])->toBe(['api', CheckToken::class])
        ->and($config['mcp']['web']['enabled'])->toBeTrue()
        ->and($config['mcp']['web']['middleware'])->toBe(['api', 'auth:api'])
        ->and($config['mcp']['local']['enabled'])->toBeFalse()
        ->and($config['authorization']['enabled'])->toBeTrue();
});

it('keeps the audit and cortex sections Keen and Cortex read, with their defaults', function (): void {
    /** @var array{audit: array<string, mixed>, keen: array<string, mixed>, cortex: array<string, mixed>, routes: array{middleware: list<string>}} $config */
    $config = impexConfigUnder('production');

    expect($config['audit'])->toBe(['enabled' => true])
        ->and($config['keen'])->toBe(['history' => ['routes' => true, 'mcp' => true]])
        ->and($config['cortex'])->toBe(['enabled' => true, 'server' => 'impex', 'tools' => null])
        ->and($config['routes']['middleware'])->toBe(['api', 'auth:api']);
});

it('reads the audit, history and cortex switches from their env names', function (): void {
    $source = (string) file_get_contents(impexConfigPath());

    expect($source)->toContain("env('IMPEX_AUDIT_ENABLED', true)")
        ->and($source)->toContain("filter_var(env('IMPEX_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN)")
        ->and($source)->toContain("filter_var(env('IMPEX_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN)")
        ->and($source)->toContain("env('IMPEX_CORTEX_ENABLED', true)");
});

it('says in its banners that Keen serves the history and Cortex picks Impex up on its own', function (): void {
    $source = (string) file_get_contents(impexConfigPath());

    expect($source)->toContain('Keen records')
        ->and($source)->toContain('GET /impex/history')
        ->and($source)->toContain('list-impex-history-tool')
        ->and($source)->toContain('Cortex offers Impex to its agents on its own');
});

it('registers the JSON API and the web MCP server by default, and no local MCP server outside local development', function (): void {
    expect(Route::has('impex.runs.index'))->toBeTrue()
        ->and(Route::has('impex.subscriber.subscriptions.index'))->toBeTrue()
        ->and(app(Registrar::class)->getWebServer('mcp/impex'))->not->toBeNull()
        ->and(app('router')->getRoutes()->match(Request::create('/mcp/impex', 'POST'))->gatherMiddleware())->toContain('auth:api');

    // The shipped config as production reads it, whatever APP_ENV this test
    // process booted with (the workbench's .env says `local`).
    /** @var array{mcp: array{local: array{enabled: bool}}} $config */
    $config = impexConfigUnder('production');

    config()->set('impex.mcp.local', $config['mcp']['local']);
    Mcp::swap($mcp = new Registrar);

    (fn () => $this->registerMcpServer())->call(new ImpexServiceProvider(app()));

    expect($config['mcp']['local']['enabled'])->toBeFalse()
        ->and($mcp->getWebServer('mcp/impex'))->not->toBeNull()
        ->and($mcp->getLocalServer('impex'))->toBeNull();
});

it('registers the local MCP server when APP_ENV is local', function (): void {
    /** @var array{mcp: array{local: array{enabled: bool}}} $config */
    $config = impexConfigUnder('local');

    config()->set('impex.mcp.local', $config['mcp']['local']);

    (fn () => $this->registerMcpServer())->call(new ImpexServiceProvider(app()));

    expect($config['mcp']['local']['enabled'])->toBeTrue()
        ->and(app(Registrar::class)->getLocalServer('impex'))->not->toBeNull();
});

it('checks the policies with authorization on, and lets any signed-in caller through with it off', function (): void {
    FakePermissions::install();
    $user = User::forceCreate(['name' => 'Cy', 'email' => 'cy@example.test', 'password' => 'x']);
    $package = app(PackageRegistry::class)->get('impex');

    config()->set('impex.authorization.enabled', true);

    expect($package->authorizes())->toBeTrue();
    $this->actingAs($user, 'api')->getJson('/impex/settings-summary')->assertForbidden();

    config()->set('impex.authorization.enabled', false);

    expect($package->authorizes())->toBeFalse();
    $this->actingAs($user, 'api')->getJson('/impex/settings-summary')->assertOk();
});

it('still reads a published v2.0 config whose authorization is a plain boolean', function (): void {
    $package = app(PackageRegistry::class)->get('impex');

    config()->set('impex.authorization', false);
    expect($package->authorizes())->toBeFalse();

    config()->set('impex.authorization', true);
    expect($package->authorizes())->toBeTrue();
});
