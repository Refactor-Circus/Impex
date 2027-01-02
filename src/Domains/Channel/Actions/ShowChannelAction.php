<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Actions;

use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelShowingActionEvent;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelShowingFailedActionEvent;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelShownActionEvent;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use Throwable;

final class ShowChannelAction
{
    public function __construct(private readonly ChannelRegistry $channels) {}

    public function execute(string $name): ChannelConfig
    {
        ChannelShowingActionEvent::dispatch($name);

        try {
            $result = $this->channels->get($name);
        } catch (Throwable $exception) {
            ChannelShowingFailedActionEvent::dispatch($exception, $name);

            throw $exception;
        }

        ChannelShownActionEvent::dispatch($result);

        return $result;
    }
}
