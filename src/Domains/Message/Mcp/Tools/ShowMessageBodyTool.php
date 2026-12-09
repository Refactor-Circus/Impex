<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Impex\Domains\Message\Mcp\Requests\ShowMessageBodyMcpRequest;
use RefactorCircus\Impex\Domains\Message\Resources\MessageBodyResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Show one ledger message\'s full body, to edit before replaying it. The body is returned only when it can be edited; otherwise `reason` says why (not kept, artifact pruned, binary, not JSON, or over the editable size). Only a JSON body can be edited.')]
final class ShowMessageBodyTool extends Tool
{
    public function handle(ShowMessageBodyMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'message' => $schema->string()->description('The message id.')->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return MessageBodyResource::structuredSchema($schema);
    }
}
