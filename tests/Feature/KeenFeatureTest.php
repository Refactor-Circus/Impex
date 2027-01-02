<?php

declare(strict_types=1);

use RefactorCircus\Keystone\Packages\PackageRegistry;

it('puts its audit behind a feature with one value for everyone', function (): void {
    $package = app(PackageRegistry::class)->get('impex');

    expect($package->features['keen'] ?? null)->toBe([
        'config' => 'audit.enabled', 'default' => true, 'everyone' => true, 'strict' => false,
    ]);

    config()->set('impex.audit', []);

    expect($package->active('keen'))->toBeTrue();

    config()->set('impex.audit.enabled', false);

    expect($package->active('keen'))->toBeFalse();
});
