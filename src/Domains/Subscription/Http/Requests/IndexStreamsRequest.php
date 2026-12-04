<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Impex\Domains\Subscription\Actions\ListStreamsAction;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;

final class IndexStreamsRequest extends SubscriptionRequest
{
    public function persist(): JsonResponse
    {
        return new JsonResponse(['data' => app(ListStreamsAction::class)->execute()]);
    }

    protected function allowsOperator(): bool
    {
        return $this->allows('viewStreams', SubscriptionModel::class);
    }
}
