<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use RefactorCircus\Impex\Domains\Message\Actions\ReplayMessageAction;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Keystone\Packages\PackageRegistry;

it('defines a flag for each of its features', function (): void {
    expect(Feature::defined())->toContain('impex.api', 'impex.mcp', 'impex.history.api', 'impex.history.mcp', 'impex.cortex', 'impex.channels', 'impex.subscribers', 'impex.replay');
});

it('closes the channels and the subscriber api each with its own flag', function (string $flag, string $method, string $uri): void {
    expect($this->json($method, $uri)->json('message'))->not->toBe('Not found.');

    Feature::for(null)->deactivate($flag);

    $this->json($method, $uri)->assertNotFound()->assertJsonPath('message', 'Not found.');
})->with([
    ['impex.channels', 'POST', '/impex/channels/unknown'],
    ['impex.subscribers', 'GET', '/impex/subscriber/streams'],
]);

it('checks the replay flag', function (): void {
    expect(app(PackageRegistry::class)->get('impex')->active('replay'))->toBeTrue();

    Feature::for(null)->deactivate('impex.replay');

    app(ReplayMessageAction::class)->execute(new MessageModel);
})->throws(ValidationException::class, 'Replaying messages is switched off.');
