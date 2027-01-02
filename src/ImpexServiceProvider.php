<?php

declare(strict_types=1);

namespace RefactorCircus\Impex;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Impex\Console\Commands\PruneCommand;
use RefactorCircus\Impex\Domains\DomainServiceProvider;
use RefactorCircus\Impex\Mcp\ImpexServer;
use RefactorCircus\Impex\Support\Authorization\ImpexAbilities;
use RefactorCircus\Impex\Support\Locks;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

class ImpexServiceProvider extends PackageServiceProvider
{
    /**
     * Describe Impex to the suite's shared runtime. Calls are authorized
     * through the Gate unless `impex.authorization.enabled` turns that off.
     * Cortex offers Impex to its agents on its own; `boot()` tells Keen who
     * may read Impex's history and registers its history route.
     */
    protected function definition(): Package
    {
        return Package::make('impex', __NAMESPACE__)
            ->label('Impex')
            ->server(ImpexServer::class)
            ->authorization()
            ->feature('api', config: 'routes.enabled', default: true)
            ->feature('mcp', config: 'mcp.web.enabled', default: true)
            ->feature('history.api', config: 'keen.history.routes', default: false, strict: true)
            ->feature('history.mcp', config: 'keen.history.mcp', default: false, strict: true)
            ->feature('cortex', config: 'cortex.enabled', default: true, everyone: true)
            ->feature('channels', config: 'routes.enabled', default: true, everyone: true)
            ->feature('subscribers', config: 'routes.enabled', default: true, everyone: true)
            ->feature('replay', config: 'messages.replay.enabled', default: true)
            ->feature('keen', config: 'audit.enabled', default: true, everyone: true)
            ->feature('spotlight', config: 'spotlight.enabled', default: true);
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/impex.php', 'impex');

        $this->registerPackage();

        // Each domain registers its own services: the engine and its
        // collaborators (Run), flows, signals and timers, batches, the
        // message ledger and channels, and the artifact store.
        $this->app->register(DomainServiceProvider::class);

        $this->app->singleton(Locks::class);

        $this->app->singleton(Impex::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The abilities Impex's policies check, for a role store to list and
        // grant.
        ImpexAbilities::define($this->app->make(Abilities::class));

        // Keen serves Impex's history where Impex asks it to; Impex decides
        // who may read it.
        Keen::authorizeHistory('impex', $this->allowsHistory(...));

        $this->registerHistoryRoutes();

        $this->registerPolicies();

        // A missing record on an Impex route answers a plain "Not found.".
        $this->registerNotFoundResponses();

        $this->registerMcpServer();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/impex.php' => config_path('impex.php'),
        ], ['impex', 'impex-config']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['impex', 'impex-migrations']);

        $this->commands([PruneCommand::class]);
    }

    /**
     * Keen's history route, `GET impex/history` (`impex.history.index`), in
     * Impex's own API group, while `impex.keen.history.routes` is `true`.
     */
    private function registerHistoryRoutes(): void
    {
        $this->loadApiRoutesFrom(fn () => Keen::historyRoutes('impex'));
    }

    /**
     * Who may read Impex's history, which Keen serves (`GET impex/history`,
     * `list-impex-history-tool`) while Impex audits: the whole history (a
     * null subject) needs `impex.audit.view`; one record's history needs that
     * or `view` on the record (`viewAny` on its class once it is gone).
     *
     * @param  Model|class-string<Model>|null  $subject
     */
    private function allowsHistory(?Authenticatable $user, Model|string|null $subject): bool
    {
        $authorizer = Authorizer::for($this->package());

        if ($authorizer->allows($user, 'impex.audit.view')) {
            return true;
        }

        return $subject !== null && $authorizer->can($user, $subject instanceof Model ? 'view' : 'viewAny', $subject);
    }
}
