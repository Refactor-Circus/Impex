<?php

declare(strict_types=1);

use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;

/*
 * The test base calls `Http::preventStrayRequests()`: no test reaches the
 * network, so a channel or transport test that forgets to fake fails rather
 * than calling a real host.
 */

it('refuses an outbound call nothing faked', function (): void {
    expect(fn () => Http::get('https://vendor.test/hooks'))->toThrow(StrayRequestException::class);
});

it('still answers a faked call', function (): void {
    Http::fake(['vendor.test/*' => Http::response(['ok' => true])]);

    expect(Http::get('https://vendor.test/hooks')->json('ok'))->toBeTrue();
});
