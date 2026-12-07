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
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

class ImpexServiceProvider extends PackageServiceProvider
{
    /**
     * Describe Impex to the suite's shared runtime. Calls are authorized
     * through the Gate unless `impex.authorization.enabled` turns that off. The
     * whole history needs `impex.audit.view`; one record's history needs
     * that or `view` on the record (`viewAny` on its class once it is gone).
     */
    protected function definition(): Package
    {
        return Package::make('impex', __NAMESPACE__)
            ->label('Impex')
            ->server(ImpexServer::class)
            ->authorization()
            ->authorizeHistory(function (?Authenticatable $user, Model|string|null $subject): bool {
                $authorizer = Authorizer::for($this->package());

                if ($authorizer->allows($user, 'impex.audit.view')) {
                    return true;
                }

                return $subject !== null && $authorizer->can($user, $subject instanceof Model ? 'view' : 'viewAny', $subject);
            });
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

        // Cortex is optional: agents get the Impex tools only when it is loaded.
        $this->registerCortex();

        $this->registerPolicies();

        // A missing record on an Impex route answers a plain "Not found.".
        $this->registerNotFoundResponses();

        $this->registerMcpServer();

        // GET impex/history: Impex's audit entries, while Impex audits
        // (refactor-circus/keen installed and impex.audit.enabled on).
        $this->loadHistoryRoutes();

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
}
