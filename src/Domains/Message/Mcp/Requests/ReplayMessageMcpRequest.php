<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Impex\Domains\Message\Actions\ReplayMessageAction;
use RefactorCircus\Impex\Domains\Message\Data\ReplayMessageData;
use RefactorCircus\Impex\Domains\Message\Resources\MessageResource;

final class ReplayMessageMcpRequest extends MessageMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allows('replay', $this->message());
    }

    protected function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:26'],
        ] + ReplayMessageData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $replay = app(ReplayMessageAction::class)->execute($this->message(), ReplayMessageData::fromValidated($validated), $this->actor());

        return (new MessageResource($replay))->toStructuredResponse();
    }
}
