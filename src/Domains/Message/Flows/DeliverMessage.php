<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Flows;

use RefactorCircus\Impex\Domains\Channel\Services\ChannelSender;
use RefactorCircus\Impex\Domains\Message\Exceptions\MessageNotSentException;
use RefactorCircus\Impex\Domains\Message\Exceptions\MessageRefusedException;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;

/**
 * The step that sends a recorded message, once per attempt. Flows run it
 * with `$this->deliver()`, which sets the channel's retries.
 */
final class DeliverMessage
{
    public function __construct(private readonly ChannelSender $sender) {}

    /**
     * @return array{message_id: string, status_code: int|null, duration_ms: int|null}
     */
    public function execute(string $messageId): array
    {
        $message = MessageModel::query()->find($messageId) ?? throw MessageRefusedException::gone($messageId);

        $result = $this->sender->attempt($message);

        if (! $result->successful) {
            $reason = is_string($result->error['message'] ?? null) ? $result->error['message'] : 'The send failed.';

            throw $result->retryable ? MessageNotSentException::because($reason) : MessageRefusedException::because($reason);
        }

        return [
            'message_id' => $result->messageId,
            'status_code' => $result->statusCode,
            'duration_ms' => $result->durationMs,
        ];
    }
}
