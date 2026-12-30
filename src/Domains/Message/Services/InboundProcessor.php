<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Services;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use RefactorCircus\Impex\Domains\Channel\Contracts\ChannelProfile;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use RefactorCircus\Impex\Domains\Flow\Support\FlowArguments;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Services\RunStarter;

/**
 * Turns a recorded inbound message into a run of its channel's flow.
 *
 * The one way in: a webhook arriving on a channel and an operator replaying
 * one both come through here, so a replay is processed exactly as the
 * original was - the channel's profile asked, its flow (or the one its
 * handler picks) started with the
 * decoded body, on its queue, and the run bound to the message.
 */
final class InboundProcessor
{
    public function __construct(
        private readonly RunStarter $starter,
        private readonly ChannelFlows $flows,
        private readonly FlowRegistry $catalogue,
        private readonly Container $container,
    ) {}

    /**
     * Whether the channel's profile turns this request into a run.
     */
    public function shouldProcess(ChannelConfig $config, Request $request): bool
    {
        $profile = $this->container->make($config->profile);

        return ! $profile instanceof ChannelProfile || $profile->shouldProcess($request, $config);
    }

    /**
     * Start the channel's flow for a recorded message and bind the run to
     * it. Null when the channel starts no flow.
     *
     * @throws DisabledFlowException when the flow is paused
     */
    public function start(ChannelConfig $config, MessageModel $message, Request $request): ?RunModel
    {
        // A redelivery is the same message, whatever its handler would pick
        // this time.
        if ($message->startedRun instanceof RunModel) {
            return $message->startedRun;
        }

        $payload = $this->decode($request);
        $flow = $this->flows->for($config, $message, $payload);

        if ($flow === null) {
            return null;
        }

        return $this->starter->start(
            slug: $flow,
            arguments: FlowArguments::takesAny($this->catalogue->class($flow)) ? [$payload] : [],
            trigger: RunTrigger::Channel,
            idempotencyKey: $message->idempotency_key,
            queue: $config->queue,
            message: $message,
        );
    }

    /**
     * The request a recorded message arrived as, rebuilt from the ledger
     * with the given body: its endpoint, method and the headers the channel
     * kept, so the profile sees what it saw the first time.
     */
    public function requestFor(MessageModel $message, string $body): Request
    {
        $server = [];

        foreach ($message->headers ?? [] as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $values = array_filter(is_array($value) ? $value : [$value], is_string(...));

            $server[in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $key : 'HTTP_'.$key] = implode(', ', $values);
        }

        return Request::create($message->endpoint, $message->method ?? 'POST', server: $server, content: $body);
    }

    /**
     * The flow's argument: the body decoded as JSON, as Laravel reads a
     * JSON request (anything else is an empty payload).
     *
     * @return array<string, mixed>
     */
    private function decode(Request $request): array
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all();

        return $payload;
    }
}
