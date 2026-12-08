<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RefactorCircus\Impex\Domains\Channel\Contracts\SignatureValidator;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Services\InboundProcessor;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;

/**
 * Receives inbound traffic on a named channel.
 *
 * The request is recorded in the ledger before anything else happens — an
 * invalid signature or a request the profile rejects is still evidence of what
 * an upstream sent, and that is exactly what the ledger is for.
 *
 * The response is immediate: the flow is queued, never run inline, so the
 * sender is not held past API Gateway's timeout.
 */
final class ReceiveMessageController
{
    public function __invoke(
        Request $request,
        string $channel,
        ChannelRegistry $channels,
        MessageRecorder $recorder,
        InboundProcessor $processor,
    ): JsonResponse {
        $config = $channels->find($channel);

        // An outbound or disabled channel receives nothing, and says no more
        // about itself than a name nobody configured.
        if ($config === null || $config->direction !== Direction::Inbound || ! $config->isActive()) {
            abort(404);
        }

        $validator = app($config->signatureValidator);
        $valid = $validator instanceof SignatureValidator
            ? $validator->isValid($request, $config)
            : false;

        $message = $recorder->record(
            direction: Direction::Inbound,
            channel: $config->name,
            transport: 'http',
            endpoint: $request->fullUrl(),
            body: $request->getContent(),
            method: $request->method(),
            headers: $recorder->filterHeaders($request->headers->all(), $config->storeHeaders),
            signatureValid: $valid,
            idempotencyKey: $this->idempotencyKey($request, $config->idempotencyHeader),
        );

        if (! $valid) {
            return new JsonResponse(['message' => 'Invalid signature.'], 403);
        }

        if (! $processor->shouldProcess($config, $request)) {
            return new JsonResponse(['message' => 'Accepted, not processed.', 'message_id' => $message->getKey()], 202);
        }

        try {
            $run = $processor->start($config, $message, $request);
        } catch (DisabledFlowException) {
            // Paused, not refused: a 503 tells the sender to try again later,
            // and its idempotency key keeps the retry from becoming a second
            // run once the flow is back on.
            return new JsonResponse([
                'message' => 'The flow behind this channel is paused. Retry later.',
                'message_id' => $message->getKey(),
            ], 503, ['Retry-After' => '300']);
        }

        if (! $run instanceof RunModel) {
            return new JsonResponse(['message' => 'Accepted.', 'message_id' => $message->getKey()], 202);
        }

        return new JsonResponse([
            'message' => 'Accepted.',
            'message_id' => $message->getKey(),
            'run_id' => $run->getKey(),
        ], 202);
    }

    private function idempotencyKey(Request $request, ?string $header): ?string
    {
        if ($header === null) {
            return null;
        }

        $value = $request->header($header);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
