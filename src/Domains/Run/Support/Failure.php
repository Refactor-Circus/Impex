<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Support;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Turns a throwable into something a database column, an API response, and an
 * operator reading the dashboard can all use.
 */
final class Failure
{
    /**
     * @return array<string, mixed>
     */
    public static function describe(Throwable $error): array
    {
        return [
            'class' => $error::class,
            'message' => $error->getMessage(),
            'file' => $error->getFile(),
            'line' => $error->getLine(),
        ];
    }

    /**
     * Describe a failed attempt of a step that has several, keeping what the
     * earlier ones ran into: the latest error at the top, and one entry per
     * attempt under `attempts`, the last 20 of them.
     *
     * @param  array<string, mixed>|null  $previous  The step's error so far.
     * @return array<string, mixed>
     */
    public static function attempt(Throwable $error, int $attempt, ?array $previous): array
    {
        $attempts = is_array($previous['attempts'] ?? null) ? array_values($previous['attempts']) : [];

        $attempts[] = [
            'attempt' => $attempt,
            'at' => Carbon::now()->toIso8601String(),
            'class' => $error::class,
            'message' => $error->getMessage(),
        ];

        return [...self::describe($error), 'attempts' => array_slice($attempts, -20)];
    }

    /**
     * The message recorded against a step or run, if there is one.
     *
     * @param  array<string, mixed>|null  $error
     */
    public static function message(?array $error): ?string
    {
        if ($error === null) {
            return null;
        }

        $message = $error['message'] ?? null;

        return is_string($message) ? $message : null;
    }
}
