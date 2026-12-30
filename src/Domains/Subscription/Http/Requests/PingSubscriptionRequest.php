<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Impex\Domains\Subscription\Actions\PingSubscriptionAction;

final class PingSubscriptionRequest extends SubscriptionRequest
{
    /**
     * Answers that the ping was accepted, not how it went: the message says
     * so once it was sent.
     */
    public function persist(): JsonResponse
    {
        $receipt = app(PingSubscriptionAction::class)->execute($this->subscription());

        return new JsonResponse(['data' => [
            'message_id' => $receipt->messageId,
            'run_id' => $receipt->runId,
        ]], 202);
    }

    protected function allowsOperator(): bool
    {
        return $this->allows('update', $this->subscription());
    }
}
