<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Data;

use RefactorCircus\Impex\Domains\Message\Enums\BodySyntax;

/**
 * A ledger message's body as an editor loads it: the content when the ledger
 * still has it, why not when it does not, and whether it may be edited.
 */
final readonly class MessageBody
{
    public const string NOT_KEPT = 'not_kept';

    public const string ARTIFACT_MISSING = 'artifact_missing';

    public const string BINARY = 'binary';

    public const string TOO_LARGE = 'too_large';

    /**
     * @param  string|null  $content  The body exactly as it crossed, or null
     *                                when the ledger no longer has it.
     * @param  string|null  $unavailable  Why there is no content:
     *                                    NOT_KEPT or ARTIFACT_MISSING.
     */
    public function __construct(
        public string $messageId,
        public ?string $content,
        public ?string $unavailable,
        public bool $binary,
        public ?string $contentType,
        public BodySyntax $syntax,
        public int $bytes,
        public int $editableMaxBytes,
    ) {}

    public function available(): bool
    {
        return $this->content !== null;
    }

    /**
     * Whether an editor may load and change it: kept, text, and no larger
     * than `impex.messages.replay.editable_max_bytes`.
     */
    public function editable(): bool
    {
        return $this->reason() === null;
    }

    /**
     * Why it cannot be edited, or null when it can.
     */
    public function reason(): ?string
    {
        return match (true) {
            $this->unavailable !== null => $this->unavailable,
            $this->binary => self::BINARY,
            $this->bytes > $this->editableMaxBytes => self::TOO_LARGE,
            default => null,
        };
    }
}
