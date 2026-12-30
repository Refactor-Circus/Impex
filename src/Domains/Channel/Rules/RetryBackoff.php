<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Seconds to wait between attempts: one number, or a list of them.
 */
final class RetryBackoff implements ValidationRule
{
    /** A week. */
    private const int MAX = 604800;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $waits = is_array($value) ? $value : [$value];

        foreach ($waits as $wait) {
            if (! is_int($wait) || $wait < 0 || $wait > self::MAX) {
                $fail(sprintf('The :attribute must be a number of seconds up to %d, or a list of them.', self::MAX));

                return;
            }
        }

        if ($waits === []) {
            $fail('The :attribute must have at least one wait.');
        }
    }
}
