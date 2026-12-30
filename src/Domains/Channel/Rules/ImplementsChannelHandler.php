<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use RefactorCircus\Impex\Domains\Channel\Contracts\ChannelHandler;

/**
 * The class name of a ChannelHandler.
 */
final class ImplementsChannelHandler implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! is_a($value, ChannelHandler::class, true)) {
            $fail(sprintf('The :attribute must be a class that implements %s.', ChannelHandler::class));
        }
    }
}
