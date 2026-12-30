<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Support;

/**
 * A sender's idempotency key, made to fit the column it is stored in.
 *
 * A key that is too long would be refused by a strict database and cut short
 * by another, where two different keys could then look like one delivery. It
 * is stored as its hash instead. A key that already reads like such a hash is
 * hashed too, so the two kinds never meet.
 */
final class IdempotencyKey
{
    public const int MAX_LENGTH = 191;

    private const string HASHED = 'sha256:';

    public static function bounded(string $key): string
    {
        $fits = mb_check_encoding($key, 'UTF-8')
            && mb_strlen($key, 'UTF-8') <= self::MAX_LENGTH
            && ! str_starts_with(strtolower($key), self::HASHED);

        return $fits ? $key : self::HASHED.hash('sha256', $key);
    }
}
