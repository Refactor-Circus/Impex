<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Impex\Domains\Message\Services\InboundProcessor;
use RefactorCircus\Impex\Domains\Message\Services\MessageBodies;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Impex\Domains\Message\Services\OutboundRecorder;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Support\ServiceProvider;

class MessageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MessageRecorder::class);

        $this->app->singleton(OutboundRecorder::class);

        $this->app->singleton(MessageBodies::class);

        $this->app->singleton(InboundProcessor::class);
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');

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

        $features = $this->app->make(Features::class);

        if (! $features->registers('impex.channels') || $this->routesAreCached()) {
            return;
        }

        $prefix = $config->get('impex.routes.prefix');
        $prefix = is_string($prefix) ? $prefix : 'impex';

        /** @var array<int, string> $middleware */
        $middleware = (array) $config->get('impex.routes.channel_middleware', ['api']);

        Route::prefix($prefix)->middleware($features->guard($middleware, ['impex.channels']))->name('impex.')->group($path);
    }
}
