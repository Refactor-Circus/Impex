<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RefactorCircus\Impex\Domains\Channel\Contracts\SignatureValidator;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Channel\Support\JsonStreamValidator;
use RefactorCircus\Impex\Domains\Channel\Support\SharedSecretValidator;
use RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Services\InboundProcessor;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Impex\Domains\Message\Support\IdempotencyKey;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;

/**
 * Receives inbound traffic on a named channel.
 *
 * The request is recorded in the ledger before anything else happens — an
 * invalid signature, a payload that is not JSON or a request the profile
 * rejects is still evidence of what an upstream sent, and that is exactly
 * what the ledger is for.
 *
 * Channels take JSON only: a content type other than application/json,
 * application/*+json or application/x-ndjson is a 415, and a body that does
 * not parse as its type (an empty one, or an NDJSON line that is not JSON,
 * included) a 422. Both are recorded as failed and start
 * no flow.
 *
 * The response is immediate: the flow is queued, never run inline, so the
 * sender is not held past API Gateway's timeout.
 */
final class ReceiveMessageController
{
    private const string UNSUPPORTED_TYPE = 'This channel accepts JSON only. Send the payload with Content-Type: application/json (or application/x-ndjson).';

    private const string INVALID_JSON = 'The payload is not valid JSON.';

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

        $refusal = $valid ? self::refusal($request) : null;

        $message = $recorder->record(
            direction: Direction::Inbound,
            channel: $config->name,
            transport: 'http',
            endpoint: $request->fullUrl(),
            body: $request->getContent(),
            method: $request->method(),
            headers: $recorder->filterHeaders($this->headers($request, $config), $config->storeHeaders),
            signatureValid: $valid,
            error: match ($refusal) {
                415 => ['message' => self::UNSUPPORTED_TYPE],
                422 => ['message' => self::INVALID_JSON],
                default => null,
            },
            // A refused request is not a delivery: its key must not make the
            // sender's corrected retry look like a duplicate.
            idempotencyKey: $refusal === null ? $this->idempotencyKey($request, $config->idempotencyHeader) : null,
        );

        if (! $valid) {
            return new JsonResponse(['message' => 'Invalid signature.'], 403);
        }

        if ($refusal === 415) {
            return new JsonResponse(['message' => self::UNSUPPORTED_TYPE, 'message_id' => $message->getKey()], 415);
        }

        if ($refusal === 422) {
            return new JsonResponse(['message' => self::INVALID_JSON, 'message_id' => $message->getKey()], 422);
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

    /**
     * The status a request is refused with for its payload: 415 for a
     * content type that is not JSON, 422 for a body that does not parse, or
     * null when it is JSON.
     */
    private static function refusal(Request $request): ?int
    {
        $kind = JsonStreamValidator::kind($request->headers->get('Content-Type'));

        if ($kind === null) {
            return 415;
        }

        return JsonStreamValidator::accepts($request->getContent(), $kind) ? null : 422;
    }

    /**
     * The request's headers, without the one that carries the channel's
     * secret itself: that never belongs in the ledger, even with `['*']`.
     *
     * @return array<string, array<int, string|null>>
     */
    private function headers(Request $request, ChannelConfig $config): array
    {
        /** @var array<string, array<int, string|null>> $headers */
        $headers = $request->headers->all();

        if ($config->signatureValidator === SharedSecretValidator::class) {
            unset($headers[strtolower($config->signatureHeader)]);
        }

        return $headers;
    }

    private function idempotencyKey(Request $request, ?string $header): ?string
    {
        if ($header === null) {
            return null;
        }

        $value = $request->header($header);

        return is_string($value) && $value !== '' ? IdempotencyKey::bounded($value) : null;
    }
}
