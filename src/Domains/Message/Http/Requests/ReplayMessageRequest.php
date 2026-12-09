<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Impex\Domains\Message\Actions\ReplayMessageAction;
use RefactorCircus\Impex\Domains\Message\Data\ReplayMessageData;
use RefactorCircus\Impex\Domains\Message\Resources\MessageResource;

final class ReplayMessageRequest extends MessageRequest
{
    public function authorize(): bool
    {
        return $this->allows('replay', $this->message());
    }

    public function rules(): array
    {
        return ReplayMessageData::rules();
    }

    /**
     * Answers with the new message: its `replayed_from_id` names the
     * original, and for an inbound replay its `run_id` the run it started.
     */
    public function persist(): JsonResponse
    {
        $replay = app(ReplayMessageAction::class)->execute($this->message(), ReplayMessageData::fromValidated($this->validated()), $this->actor());

        return (new MessageResource($replay))->response()->setStatusCode(201);
    }
}
