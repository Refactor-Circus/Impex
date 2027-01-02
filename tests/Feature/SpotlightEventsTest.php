<?php

declare(strict_types=1);

use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/*
 * The events Spotlight tracks for Impex when it is installed. Nothing here
 * needs Spotlight: Impex only names them.
 */

it('names finished action events of its own, each once', function (): void {
    $events = (array) config('impex.spotlight.events');

    expect($events)->not->toBeEmpty()
        ->and(array_unique($events))->toHaveCount(count($events));

    foreach ($events as $class => $name) {
        expect(is_subclass_of((string) $class, ActionFinishedEvent::class))->toBeTrue("{$class} is not a finished action event.")
            ->and(app(PackageRegistry::class)->for((string) $class)?->key)->toBe('impex')
            ->and($name)->toBeString()->not->toBe('');
    }
});

it('is tracked until it is switched off', function (): void {
    $package = app(PackageRegistry::class)->get('impex');

    expect($package->declares('spotlight'))->toBeTrue()
        ->and($package->active('spotlight'))->toBeTrue();

    config()->set('impex.spotlight.enabled', false);

    expect($package->active('spotlight'))->toBeFalse();
});
