<?php

declare(strict_types=1);

use Laravel\Passport\Http\Middleware\CheckToken;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;

/**
 * A JWT-shaped token naming the given client, signed by nobody.
 */
function forgedToken(string $client): string
{
    $encode = fn (array $part): string => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');

    return $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode(['aud' => $client, 'sub' => '']).'.'.rtrim(strtr(base64_encode('not-a-signature'), '+/', '-_'), '=');
}

it('ships the subscriber API behind Passport\'s token check', function (): void {
    /** @var array<string, mixed> $config */
    $config = require dirname(__DIR__, 2).'/config/impex.php';

    expect($config['routes']['subscriber_middleware'])->toBe(['api', CheckToken::class]);
});

it('refuses a caller with no token on the default stack', function (): void {
    SubscriberModel::factory()->create(['client_id' => 'acme']);

    $this->getJson('/impex/subscriber/streams')->assertUnauthorized();
    $this->getJson('/impex/subscriber/subscriptions')->assertUnauthorized();
});

it('refuses a forged token that names a registered subscriber\'s client', function (): void {
    SubscriberModel::factory()->create(['client_id' => 'acme']);

    $this->getJson('/impex/subscriber/subscriptions', ['Authorization' => 'Bearer '.forgedToken('acme')])
        ->assertUnauthorized();
});
