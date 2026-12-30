<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Impex\Domains\Channel\Data\RetryPolicy;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelSender;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use RefactorCircus\Impex\Domains\Flow\Support\FlowArguments;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Exceptions\MessageRefusedException;
use RefactorCircus\Impex\Domains\Message\Flows\SendMessageFlow;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Services\RunStarter;
use RefactorCircus\Impex\Domains\Run\Support\CurrentRun;

/**
 * Turns an outbound message into a ledger row and a run that sends it: the
 * mirror of InboundProcessor.
 *
 * The run is of the channel's own flow when it names one, and otherwise of
 * the built-in SendMessageFlow. A channel whose flow is paused still accepts:
 * the run is created and held, and starts once the flow is resumed.
 */
final class OutboundProcessor
{
    public function __construct(
        private readonly ChannelSender $sender,
        private readonly ChannelRegistry $channels,
        private readonly ChannelFlows $flows,
        private readonly FlowRegistry $catalogue,
        private readonly RunStarter $starter,
        private readonly LoopGuard $loops,
        private readonly CurrentRun $current,
        private readonly MessageRecorder $recorder,
        private readonly MessageSettler $settler,
        private readonly Config $config,
    ) {}

    /**
     * Record a message and queue the run that sends it.
     */
    public function accept(string|ChannelConfig $channel, OutboundMessage $message): Receipt
    {
        $config = $this->sender->available($channel);

        if ($message->link('run_id') === null && $this->current->runId() !== null) {
            $message = $message->linked(['run_id' => $this->current->runId(), 'step_id' => $this->current->stepId()]);
        }

        $this->loops->check($config->name, $message->link('run_id'));

        $message = $this->sender->checked($config, $message);

        // The row and its run are written together: a message is never
        // accepted without something to send it.
        return DB::transaction(function () use ($config, $message): Receipt {
            $recorded = $this->alreadyAccepted($config, $message) ?? $this->sender->record($config, $message, envelope: true);

            return new Receipt(
                messageId: (string) $recorded->getKey(),
                runId: $recorded->started_run_id ?? (string) $this->start($config, $recorded, $message)->getKey(),
            );
        });
    }

    /**
     * Write on a message what came of a send its channel's flow made itself.
     *
     * A message that got across stays sent: a failure reported after that is
     * a repeat's, and is ignored.
     *
     * @throws MessageRefusedException when it is not an outbound message in the ledger
     */
    public function report(string $messageId, TransportResult $result, ?int $durationMs = null): MessageModel
    {
        $message = MessageModel::query()->find($messageId) ?? throw MessageRefusedException::gone($messageId);

        if ($message->direction !== Direction::Outbound) {
            throw MessageRefusedException::notOutbound($messageId);
        }

        if ($message->sent_at !== null && ! $result->successful) {
            return $message;
        }

        $this->recorder->finish($message, $result, $durationMs, $this->channels->find($message->channel)->storeHeaders ?? []);

        // Settled already when its run was done before the outcome was known.
        if ($message->startedRun?->status->isFinished() === true) {
            $this->settler->settle($message, failed: ! $result->successful);
        }

        return $message;
    }

    /**
     * How a channel's messages are retried.
     */
    public function retryPolicy(string $channel): RetryPolicy
    {
        /** @var array<string, mixed>|null $defaults */
        $defaults = $this->config->get('impex.outbound.retry');

        return RetryPolicy::from($this->channels->find($channel)?->retry, $defaults);
    }

    private function alreadyAccepted(ChannelConfig $config, OutboundMessage $message): ?MessageModel
    {
        return $message->idempotencyKey === null ? null : MessageModel::query()
            ->where('channel', $config->name)
            ->where('idempotency_key', $message->idempotencyKey)
            ->first();
    }

    private function start(ChannelConfig $config, MessageModel $recorded, OutboundMessage $message): RunModel
    {
        $payload = $this->flows->any($config) && $message->body !== null ? json_decode($message->body, true) : [];
        $payload = is_array($payload) ? $payload : ['value' => $payload];
        $flow = $this->flows->for($config, $recorded, $payload) ?? SendMessageFlow::SLUG;

        return $this->starter->start(
            slug: $flow,
            // A flow that takes no argument reads the message from the ledger.
            arguments: FlowArguments::takesAny($this->catalogue->class($flow)) ? [$payload] : [],
            trigger: RunTrigger::Channel,
            // The message is unique to its channel and key, where the key
            // alone may be in use on another channel with the same flow.
            idempotencyKey: (string) $recorded->getKey(),
            queue: $config->queue,
            message: $recorded,
            hold: true,
        );
    }
}
