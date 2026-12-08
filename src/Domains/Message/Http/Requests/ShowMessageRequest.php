<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Impex\Domains\Message\Actions\ShowMessageAction;
use RefactorCircus\Impex\Domains\Message\Resources\MessageResource;

final class ShowMessageRequest extends MessageRequest
{
    public function authorize(): bool
    {
        return $this->allows('view', $this->message());
    }

    public function persist(): JsonResponse
    {
        return (new MessageResource(app(ShowMessageAction::class)->execute($this->message())))->response();
    }
}
