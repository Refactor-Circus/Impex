<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use RefactorCircus\Impex\Domains\Message\Flows\SendMessageFlow;
use RefactorCircus\Impex\Domains\Message\Services\ChannelFlows;
use RefactorCircus\Impex\Domains\Message\Services\InboundProcessor;
use RefactorCircus\Impex\Domains\Message\Services\MessageBodies;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Impex\Domains\Message\Services\MessageSettler;
use RefactorCircus\Impex\Domains\Message\Services\OutboundProcessor;
use RefactorCircus\Impex\Domains\Message\Services\OutboundRecorder;
use RefactorCircus\Impex\Domains\Run\Events\RunCompleted;
use RefactorCircus\Impex\Domains\Run\Events\RunFailed;
use RefactorCircus\Keystone\Support\ServiceProvider;

class MessageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MessageRecorder::class);

        $this->app->singleton(OutboundRecorder::class);

        $this->app->singleton(MessageBodies::class);

        $this->app->singleton(ChannelFlows::class);

        $this->app->singleton(InboundProcessor::class);

        $this->app->singleton(OutboundProcessor::class);

        $this->app->singleton(MessageSettler::class);
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');

        // Not resolved here: packages that boot later may still be waiting to
        // register their flows when the registry is first resolved.
        $this->callAfterResolving(FlowRegistry::class, function (FlowRegistry $flows): void {
            $flows->register(SendMessageFlow::SLUG, SendMessageFlow::class);
        });

        Event::listen([RunCompleted::class, RunFailed::class], [MessageSettler::class, 'handle']);

        $this->loadChannelRoutesFrom(__DIR__.'/routes/channels.php');
    }

    /**
     * Load a routes file inside the inbound channel route group.
     *
     * Inbound channel endpoints authenticate per request with the channel's
     * signing secret, not with an operator's session or token, so they carry
     * their own stack (`impex.routes.channel_middleware`) rather than the JSON
     * API's. Putting them behind the operator middleware would lock out the
     * very senders they exist to receive - an upstream has no user and no role.
     */
    private function loadChannelRoutesFrom(string $path): void
    {
        $config = $this->app->make(Repository::class);

        if (! $this->package()->flag('routes.enabled', true) || $this->routesAreCached()) {
            return;
        }

        $prefix = $config->get('impex.routes.prefix');
        $prefix = is_string($prefix) ? $prefix : 'impex';

        /** @var array<int, string> $middleware */
        $middleware = (array) $config->get('impex.routes.channel_middleware', ['api']);

        Route::prefix($prefix)->middleware($middleware)->name('impex.')->group($path);
    }
}
