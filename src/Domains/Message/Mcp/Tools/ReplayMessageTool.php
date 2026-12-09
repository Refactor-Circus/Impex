<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Impex\Domains\Message\Mcp\Requests\ReplayMessageMcpRequest;
use RefactorCircus\Impex\Domains\Message\Resources\MessageResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Replay a ledger message through the path it took, unchanged or with an edited body. Inbound, the body is fed to its channel\'s flow and starts a new run; outbound, it is sent again through its channel\'s transport. The original is never changed: answers with the new message, whose replayed_from_id names it. Failed messages need impex.messages.replay, any other impex.messages.replay-any.')]
final class ReplayMessageTool extends Tool
{
    public function handle(ReplayMessageMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'message' => $schema->string()->description('The id of the message to replay.')->required(),
            'body' => $schema->string()->description('The edited body, as it should be sent or received. Leave it out to replay the original unchanged. Only a JSON body can be edited, and the edit must be valid JSON.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return MessageResource::structuredSchema($schema);
    }
}
