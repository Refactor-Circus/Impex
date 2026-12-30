<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Contracts;

/**
 * An exception another attempt cannot fix, such as a payload the other side
 * will never accept. A step or batch item that throws one fails at once,
 * whatever attempts it has left.
 */
interface DoNotRetry
{
    //
}
