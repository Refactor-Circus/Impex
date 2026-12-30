<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Data;

/**
 * What came of one attempt to send a recorded message.
 *
 * @internal Impex's own: Impex::send() answers with a Receipt.
 */
final readonly class SendResult
{
    /**
     * @param  array<string, mixed>|null  $error
     * @param  bool  $retryable  Whether another attempt could go better.
     */
    public function __construct(
        public string $messageId,
        public bool $successful,
        public ?int $statusCode = null,
        public ?int $durationMs = null,
        public ?array $error = null,
        public bool $retryable = true,
    ) {}
}
