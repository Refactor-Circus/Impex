<?php

declare(strict_types=1);

use RefactorCircus\Impex\Domains\Message\Support\IdempotencyKey;

it('keeps a key that fits', function (string $key): void {
    expect(IdempotencyKey::bounded($key))->toBe($key);
})->with([
    'a short key' => ['evt_1'],
    'the longest key' => [str_repeat('k', 191)],
    'the longest key in multibyte characters' => [str_repeat('é', 191)],
]);

it('hashes a key that does not', function (string $key): void {
    expect(IdempotencyKey::bounded($key))->toBe('sha256:'.hash('sha256', $key))
        ->and(strlen(IdempotencyKey::bounded($key)))->toBeLessThanOrEqual(IdempotencyKey::MAX_LENGTH);
})->with([
    'one character too long' => [str_repeat('k', 192)],
    'not utf-8' => ["evt_\xff"],
    'one that reads like a hash' => ['SHA256:'.str_repeat('a', 64)],
]);

it('never gives a long key and its stored form the same value', function (): void {
    $long = str_repeat('k', 500);

    expect(IdempotencyKey::bounded(IdempotencyKey::bounded($long)))->not->toBe(IdempotencyKey::bounded($long));
});
