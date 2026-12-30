<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Exceptions;

use RefactorCircus\Impex\Exceptions\ImpexException;

final class CannotRetryRunException extends ImpexException
{
    /**
     * The work the later steps were built on has been undone, so picking the
     * run up where it failed would carry on from something no longer there.
     */
    public static function rolledBack(string $runId): self
    {
        return new self(sprintf('The run [%s] was rolled back, so it cannot be retried. Start a new run instead.', $runId));
    }

    public static function child(string $runId, string $flow): self
    {
        return new self(sprintf('The run [%s] failed on its child flow [%s], whose run was not a failed one, so there is nothing to retry. Start a new run instead.', $runId, $flow));
    }
}
