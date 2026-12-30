<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use RefactorCircus\Impex\Domains\Channel\Support\SharedSecretValidator;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Tests\Fixtures\Calls;
use RefactorCircus\Impex\Tests\Fixtures\PayloadFlow;

beforeEach(function (): void {
    Calls::reset();
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['ingest' => PayloadFlow::class]);
});

/**
 * @param  array<string, mixed>  $channel
 */
function deliverWithSecret(array $channel, ?string $secret): TestResponse
{
    config()->set('impex.channels', ['erp' => [
        'direction' => 'inbound',
        'signature_validator' => SharedSecretValidator::class,
        'signature_header' => 'X-Channel-Secret',
        'flow' => 'ingest',
        'store_headers' => ['*'],
        ...$channel,
    ]]);

    return test()->call('POST', '/impex/channels/erp', server: array_filter([
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_CHANNEL_SECRET' => $secret,
    ], is_string(...)), content: '{"sku":"ABC-1"}');
}

it('accepts the current secret and an older one still listed', function (string $secret): void {
    deliverWithSecret(['credentials' => ['signing_secret' => 'new-secret', 'secrets' => ['old-secret']]], $secret)->assertStatus(202);

    expect(Calls::count('ingest'))->toBe(1);
})->with(['new-secret', 'old-secret']);

it('refuses anything else', function (?string $secret): void {
    deliverWithSecret(['signing_secret' => 'new-secret'], $secret)->assertStatus(403);

    expect(Calls::count('ingest'))->toBe(0)
        ->and(MessageModel::query()->sole()->signature_valid)->toBeFalse();
})->with(['a wrong secret' => 'nope', 'part of the secret' => 'new-secre', 'an empty header' => '', 'no header' => null]);

it('accepts nothing on a channel without a secret', function (array $channel, ?string $secret): void {
    deliverWithSecret($channel, $secret)->assertStatus(403);

    expect(Calls::count('ingest'))->toBe(0);
})->with([
    'none configured' => [[]],
    'an empty one' => [['signing_secret' => '', 'credentials' => ['secrets' => ['', null]]]],
])->with(['a guess' => 'anything', 'an empty header' => '', 'no header' => null]);

it('never keeps the secret in the ledger', function (string $secret): void {
    deliverWithSecret(['signing_secret' => 'new-secret'], $secret);

    $headers = MessageModel::query()->sole()->headers;

    expect($headers)->toHaveKey('content-type')->not->toHaveKey('x-channel-secret')
        ->and(json_encode($headers))->not->toContain($secret);
})->with(['new-secret', 'mistyped-secret']);
