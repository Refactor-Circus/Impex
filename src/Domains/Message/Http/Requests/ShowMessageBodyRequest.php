<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Impex\Domains\Message\Actions\ShowMessageBodyAction;
use RefactorCircus\Impex\Domains\Message\Resources\MessageBodyResource;

final class ShowMessageBodyRequest extends MessageRequest
{
    public function authorize(): bool
    {
        return $this->allows('view', $this->message());
    }

    public function persist(): JsonResponse
    {
        return (new MessageBodyResource(app(ShowMessageBodyAction::class)->execute($this->message())))->response();
    }
}
