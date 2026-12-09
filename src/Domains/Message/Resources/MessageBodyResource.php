<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Impex\Domains\Message\Data\MessageBody;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A ledger message's full body, for an editor: the content when it can be
 * edited, otherwise why not.
 *
 * @property MessageBody $resource
 */
final class MessageBodyResource extends JsonResource
{
    public function __construct(MessageBody $body)
    {
        parent::__construct($body);
    }

    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The message id.')->required(),
            'available' => $schema->boolean()->description('Whether the ledger still has the body, so the message can be replayed.')->required(),
            'editable' => $schema->boolean()->description('Whether the body can be edited before a replay.')->required(),
            'reason' => $schema->string()->enum([MessageBody::NOT_KEPT, MessageBody::ARTIFACT_MISSING, MessageBody::BINARY, MessageBody::NOT_JSON, MessageBody::NDJSON, MessageBody::TOO_LARGE, null])->nullable()
                ->description('Why the body cannot be edited: not_kept (the channel\'s body policy), artifact_missing (pruned), binary, not_json (it cannot be replayed either: channels carry JSON only), ndjson (one JSON value per line: it replays unchanged, but cannot be edited), or too_large (over editable_max_bytes). Null when it can; a body that cannot be edited can still be replayed unchanged.')->required(),
            'body' => $schema->string()->nullable()->description('The body exactly as it crossed, when it can be edited.')->required(),
            'bytes' => $schema->integer()->required(),
            'content_type' => $schema->string()->nullable()->description('The content type among the headers the channel kept.')->required(),
            'editable_max_bytes' => $schema->integer()->description('The largest body that can be edited (impex.messages.replay.editable_max_bytes).')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $body = $this->resource;

        return [
            'id' => $body->messageId,
            'available' => $body->available(),
            'editable' => $body->editable(),
            'reason' => $body->reason(),
            'body' => $body->editable() ? $body->content : null,
            'bytes' => $body->bytes,
            'content_type' => $body->contentType,
            'editable_max_bytes' => $body->editableMaxBytes,
        ];
    }
}
