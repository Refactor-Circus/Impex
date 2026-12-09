<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Keystone\Audit\Contracts\Auditable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A ledger message was replayed: `$replay` is the new message, linked to
 * `$message`, which is unchanged.
 *
 * Its audit entry is about the original and carries the replay's id and a
 * summary of the edit - lines added and removed, sizes and sha256s - never
 * the body, which may hold credentials or personal data the channel's body
 * policy chose not to keep.
 */
final class MessageReplayedActionEvent implements ActionFinishedEvent, Auditable
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array{lines_added: int, lines_removed: int, bytes_before: int, bytes_after: int, sha256_before: string, sha256_after: string}  $diff
     */
    public function __construct(
        public MessageModel $message,
        public MessageModel $replay,
        public array $diff,
        public ?Model $actor = null,
    ) {}

    public function auditSubject(): Model
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function auditContext(): array
    {
        return [
            'original_id' => $this->message->id,
            'replay_id' => $this->replay->id,
            'direction' => $this->message->direction->value,
            'channel' => $this->message->channel,
            'body_edited' => $this->replay->body_edited,
            'diff' => $this->diff,
        ];
    }
}
