<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RefactorCircus\Impex\Domains\Channel\Actions\DeleteChannelAction;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelDeletingFailedActionEvent;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

it('fires a failed event when an action throws, and lets the exception through', function (): void {
    $subject = (new ChannelModel)->forceFill(['id' => 1]);
    $subject->exists = true;
    $gone = new RuntimeException('The database is gone.');
    $failed = [];
    $finished = [];
    $down = false;

    Event::listen(ChannelDeletingFailedActionEvent::class, function (ChannelDeletingFailedActionEvent $event) use (&$failed): void {
        $failed[] = $event;
    });
    Event::listen(ActionFinishedEvent::class, function (ActionFinishedEvent $event) use (&$finished): void {
        $finished[] = $event::class;
    });
    // Last in line, so listeners of the starting event still reach the database.
    Event::listen(ActionStartingEvent::class, function () use (&$down): void {
        $down = true;
    });
    DB::connection()->beforeExecuting(function () use (&$down, $gone): void {
        if ($down) {
            throw $gone;
        }
    });

    expect(fn (): mixed => app(DeleteChannelAction::class)->execute($subject))->toThrow($gone);
    $down = false;

    expect($failed)->toHaveCount(1)
        ->and($failed[0]->exception)->toBe($gone)
        ->and($failed[0]->channel)->toBe($subject)
        ->and($finished)->toBe([]);
});
