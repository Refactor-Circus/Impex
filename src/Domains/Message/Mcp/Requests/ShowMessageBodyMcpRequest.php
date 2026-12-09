<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Impex\Domains\Message\Actions\ShowMessageBodyAction;
use RefactorCircus\Impex\Domains\Message\Resources\MessageBodyResource;

final class ShowMessageBodyMcpRequest extends MessageMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allows('view', $this->message());
    }

    protected function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:26'],
        ];
    }

    protected function handle(array $validated): ResponseFactory
    {
        $body = app(ShowMessageBodyAction::class)->execute($this->message());

        return (new MessageBodyResource($body))->toStructuredResponse();
    }
}
