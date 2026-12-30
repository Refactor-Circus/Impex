<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Exceptions;

use RefactorCircus\Impex\Exceptions\ImpexException;

/**
 * A step that keeps being run without getting anywhere.
 */
final class StalledStepException extends ImpexException
{
    public static function cursor(string $action, ?string $cursor): self
    {
        return new self(sprintf(
            'The action [%s] yielded the same cursor [%s] twice, so it is not making progress. '.
            'Advance the cursor past the work already done before yielding.',
            $action,
            $cursor ?? 'null',
        ));
    }

    public static function leaseLapsed(string $action): self
    {
        return new self(sprintf(
            'The worker running the action [%s] never came back, and neither did the one that tried again. '.
            'It was probably killed: check its memory use and how long it runs.',
            $action,
        ));
    }

    public static function resumptions(string $action, int $resumptions): self
    {
        return new self(sprintf(
            'The action [%s] resumed %d times without finishing, above the configured ceiling '.
            '(impex.limits.max_resumptions). Raise the limit or widen the work done per invocation.',
            $action,
            $resumptions,
        ));
    }
}
