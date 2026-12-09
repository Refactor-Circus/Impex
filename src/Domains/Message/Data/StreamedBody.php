<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Data;

/**
 * A body that was streamed rather than held: its size, its sha256, and the
 * spool it can be read back from (from the start) to keep it in the ledger.
 */
final readonly class StreamedBody
{
    /**
     * @param  resource  $spool
     */
    public function __construct(
        public mixed $spool,
        public int $bytes,
        public ?string $sha256,
    ) {}
}
