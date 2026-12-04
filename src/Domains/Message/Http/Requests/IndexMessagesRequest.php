<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Impex\Domains\Message\Actions\ListMessagesAction;
use RefactorCircus\Impex\Domains\Message\Data\ListMessagesData;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Message\Resources\MessageResource;
use RefactorCircus\Impex\Support\Authorization\ImpexAbilities;
use RefactorCircus\Keystone\Http\Requests\Request;

final class IndexMessagesRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', MessageModel::class);
    }

    public function rules(): array
    {
        return ListMessagesData::rules();
    }

    public function persist(): JsonResponse
    {
        $messages = app(ListMessagesAction::class)->execute(ListMessagesData::fromValidated($this->validated()), ImpexAbilities::viewer($this->actor(), 'impex.messages.view'));

        return MessageResource::collection($messages)->response();
    }
}
