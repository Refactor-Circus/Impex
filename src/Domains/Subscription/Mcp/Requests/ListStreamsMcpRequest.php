<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Impex\Domains\Subscription\Actions\ListStreamsAction;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;

final class ListStreamsMcpRequest extends SubscriptionMcpRequest
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewStreams', SubscriptionModel::class);
    }

    protected function handle(array $validated): ResponseFactory
    {
        return $this->structuredCollection(app(ListStreamsAction::class)->execute());
    }
}
