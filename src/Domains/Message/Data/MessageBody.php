<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Data;

/**
 * A ledger message's body as an editor loads it: the content when the ledger
 * still has it, why not when it does not, and whether it may be edited.
 */
final readonly class MessageBody
{
    public const string NOT_KEPT = 'not_kept';

    public const string ARTIFACT_MISSING = 'artifact_missing';

    public const string BINARY = 'binary';

    public const string NOT_JSON = 'not_json';

    public const string NDJSON = 'ndjson';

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
        /** Whether the body parses as JSON, as everything a channel carries must. */
        public bool $json,
        /** Whether it is NDJSON (one JSON value per line) rather than one document; it replays, but the editor cannot show it. */
        public bool $ndjson,
        public int $bytes,
        public int $editableMaxBytes,
    ) {}

    public function available(): bool
    {
        return $this->content !== null;
    }

    /**
     * Whether an editor may load and change it: kept, text, JSON, and no
     * larger than `impex.messages.replay.editable_max_bytes`.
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
            ! $this->json => self::NOT_JSON,
            $this->ndjson => self::NDJSON,
            $this->bytes > $this->editableMaxBytes => self::TOO_LARGE,
            default => null,
        };
    }
}
