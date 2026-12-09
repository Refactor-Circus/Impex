<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel;

use Illuminate\Support\Facades\Event;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelDeletedEvent;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelSavedEvent;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelSender;
use RefactorCircus\Impex\Domains\Channel\Services\TransportManager;
use RefactorCircus\Impex\Domains\Channel\Support\EndpointGuard;
use RefactorCircus\Keystone\Support\ServiceProvider;

class ChannelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChannelRegistry::class);

        $this->app->singleton(TransportManager::class);

        $this->app->singleton(ChannelSender::class);

        $this->app->singleton(EndpointGuard::class);
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');

        // However a channel changes — an action, a seeder, tinker — this
        // process stops serving the old copy of it.
        Event::listen(
            [ChannelSavedEvent::class, ChannelDeletedEvent::class],
            function (): void {
                $this->app->make(ChannelRegistry::class)->flush();
            },
        );
    }
}
