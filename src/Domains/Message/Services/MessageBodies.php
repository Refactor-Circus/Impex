<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Services;

use Illuminate\Contracts\Config\Repository as Config;
use RefactorCircus\Impex\Domains\Artifact\Exceptions\PayloadException;
use RefactorCircus\Impex\Domains\Channel\Support\JsonStreamValidator;
use RefactorCircus\Impex\Domains\Message\Data\MessageBody;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;

/**
 * Reads a ledger message's body back for an editor or a replay, saying why
 * when it cannot: the channel's body policy did not keep it, or the artifact
 * that held a large one is gone.
 */
final class MessageBodies
{
    public function __construct(
        private readonly MessageRecorder $recorder,
        private readonly Config $config,
    ) {}

    public function read(MessageModel $message): MessageBody
    {
        [$content, $unavailable] = $this->content($message);
        $contentType = $this->contentType($message->headers);

        return new MessageBody(
            messageId: $message->id,
            content: $content,
            unavailable: $unavailable,
            binary: $message->body_encoding === 'base64',
            contentType: $contentType,
            json: $content !== null && (json_validate($content) || JsonStreamValidator::isNdjson($content)),
            ndjson: $content !== null && ! json_validate($content) && JsonStreamValidator::isNdjson($content),
            bytes: $content === null ? $message->bytes : strlen($content),
            editableMaxBytes: $this->editableMaxBytes(),
        );
    }

    /**
     * The largest body an editor may load and a replay may carry
     * (`impex.messages.replay.editable_max_bytes`).
     */
    public function editableMaxBytes(): int
    {
        $value = $this->config->get('impex.messages.replay.editable_max_bytes', 1048576);

        return is_numeric($value) ? max(0, (int) $value) : 1048576;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function content(MessageModel $message): array
    {
        if ($message->body === null && $message->body_artifact_id === null) {
            // No sha256 and no size means there was no body to keep: an
            // empty request is still a request, and replays as one.
            return $message->body_sha256 === null && $message->bytes === 0
                ? ['', null]
                : [null, MessageBody::NOT_KEPT];
        }

        try {
            $content = $this->recorder->body($message);
        } catch (PayloadException) {
            return [null, MessageBody::ARTIFACT_MISSING];
        }

        return $content === null ? [null, MessageBody::NOT_KEPT] : [$content, null];
    }

    /**
     * The content type among the headers the channel kept, whatever their
     * case, as one value.
     *
     * @param  array<string, mixed>|null  $headers
     */
    private function contentType(?array $headers): ?string
    {
        foreach ($headers ?? [] as $name => $value) {
            if (strtolower($name) !== 'content-type') {
                continue;
            }

            $first = is_array($value) ? reset($value) : $value;

            return is_string($first) && $first !== '' ? $first : null;
        }

        return null;
    }
}
