<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Impex\Domains\Subscription\Actions\ListSubscribersAction;
use RefactorCircus\Impex\Domains\Subscription\Data\ListSubscribersData;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use RefactorCircus\Impex\Domains\Subscription\Resources\SubscriberResource;
use RefactorCircus\Impex\Support\Authorization\ImpexAbilities;
use RefactorCircus\Keystone\Http\Requests\Request;

final class IndexSubscribersRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', SubscriberModel::class);
    }

    public function rules(): array
    {
        return ListSubscribersData::rules();
    }

    public function persist(): JsonResponse
    {
        return SubscriberResource::collection(app(ListSubscribersAction::class)->execute(ListSubscribersData::fromValidated($this->validated()), ImpexAbilities::viewer($this->actor(), 'impex.subscribers.view')))->response();
    }
}
