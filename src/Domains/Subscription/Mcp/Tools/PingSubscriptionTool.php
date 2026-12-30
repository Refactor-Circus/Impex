<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Impex\Domains\Subscription\Mcp\Requests\PingSubscriptionMcpRequest;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Queue a signed, empty ping to a subscription\'s endpoint. Answers that it was accepted; show-message-tool says how the endpoint answered once it was sent.')]
final class PingSubscriptionTool extends Tool
{
    public function handle(PingSubscriptionMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'subscription' => $schema->string()->description('The subscription id.')->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'message_id' => $schema->string()->description('The ledger message the ping was recorded as.')->required(),
            'run_id' => $schema->string()->description('The run that sends it.')->required(),
        ];
    }
}
