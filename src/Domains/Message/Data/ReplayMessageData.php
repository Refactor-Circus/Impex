<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ReplayMessageAction: the body to replay, or none to replay the
 * message exactly as it was recorded.
 */
final readonly class ReplayMessageData extends Data
{
    public function __construct(
        public ?string $body = null,
    ) {}

    /**
     * Only the shape: whether the original is JSON, and whether an edit is
     * valid JSON within the editable limit, depend on the message, so the
     * action checks those.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'body' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
