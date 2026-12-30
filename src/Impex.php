<?php

declare(strict_types=1);

namespace RefactorCircus\Impex;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\LazyCollection;
use RefactorCircus\Impex\Domains\Artifact\Services\PayloadStore;
use RefactorCircus\Impex\Domains\Batch\Models\BatchItemModel;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Channel\Services\TransportManager;
use RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Exceptions\MessageRefusedException;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Impex\Domains\Message\Services\MessageSettler;
use RefactorCircus\Impex\Domains\Message\Services\OutboundProcessor;
use RefactorCircus\Impex\Domains\Message\Services\OutboundRecorder;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Exceptions\CannotRetryRunException;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Services\Engine;
use RefactorCircus\Impex\Domains\Run\Services\RunRetrier;
use RefactorCircus\Impex\Domains\Run\Services\RunStarter;
use RefactorCircus\Impex\Domains\Run\Support\RunHandle;
use RefactorCircus\Impex\Domains\Run\Support\RunQuery;
use RefactorCircus\Impex\Domains\Signal\Exceptions\CannotSignalTerminalRunException;
use RefactorCircus\Impex\Domains\Signal\Models\SignalModel;
use RefactorCircus\Impex\Domains\Subscription\Services\Streams;

/**
 * The package's public entry point.
 */
class Impex
{
    public function __construct(
        private readonly FlowRegistry $flows,
        private readonly Engine $engine,
        private readonly PayloadStore $payloads,
        private readonly MessageRecorder $messages,
        private readonly OutboundRecorder $outbound,
        private readonly ChannelRegistry $channels,
        private readonly OutboundProcessor $outgoing,
        private readonly TransportManager $transports,
        private readonly Streams $streams,
        private readonly RunStarter $starter,
        private readonly RunRetrier $retrier,
        private readonly MessageSettler $settler,
    ) {}

    /**
     * The flow catalogue.
     */
    public function flows(): FlowRegistry
    {
        return $this->flows;
    }

    /**
     * Start a run and queue its first drive.
     *
     * Returns immediately with a pending run — nothing is executed inline, so
     * a trigger endpoint can respond inside API Gateway's timeout however long
     * the flow takes to finish. Inside a database transaction the drive is
     * queued when it commits.
     *
     * @param  array<int|string, mixed>  $arguments  Positional, or keyed by
     *                                               parameter name to be applied
     *                                               as named arguments.
     * @param  array<string, string>  $tags
     * @param  iterable<int|string, Model>  $owners  models keyed by role
     * @param  string|null  $queue  The queue its jobs run on; null for the
     *                              flow's override, then the default.
     *
     * @throws DisabledFlowException when the flow is paused
     */
    public function run(
        string $slug,
        array $arguments = [],
        RunTrigger $trigger = RunTrigger::Code,
        ?string $idempotencyKey = null,
        array $tags = [],
        iterable $owners = [],
        ?string $version = null,
        DateTimeInterface|int|null $expiresAt = null,
        ?string $queue = null,
        ?string $connection = null,
    ): RunModel {
        return $this->starter->start($slug, $arguments, $trigger, $idempotencyKey, $tags, $owners, $version, $expiresAt, $queue, $connection);
    }

    /**
     * Start a run and drive it to completion in this process.
     *
     * For tests, and for short flows behind a request. Steps execute inline
     * rather than being queued, so nothing here needs a worker. A flow that
     * parks on a signal or a timer will not finish and is returned waiting,
     * its parked step untouched: delivering the signal, or the timer firing
     * on `impex:tick`, resumes it. The budget is `impex.limits.sync_seconds`.
     *
     * @param  array<int|string, mixed>  $arguments  Positional, or keyed by
     *                                               parameter name.
     * @param  array<string, string>  $tags
     * @param  iterable<int|string, Model>  $owners
     */
    public function runSync(
        string $slug,
        array $arguments = [],
        RunTrigger $trigger = RunTrigger::Code,
        ?string $idempotencyKey = null,
        array $tags = [],
        iterable $owners = [],
        ?string $version = null,
        ?int $seconds = null,
    ): RunModel {
        $run = $this->run($slug, $arguments, $trigger, $idempotencyKey, $tags, $owners, $version);

        /** @var int $budget */
        $budget = $seconds ?? config('impex.limits.sync_seconds', 15);

        return $this->engine->driveToCompletion($run, $budget);
    }

    /**
     * Ask for runs.
     */
    public function query(): RunQuery
    {
        return new RunQuery;
    }

    /**
     * A run you can act on directly.
     */
    public function handle(RunModel|string $run): RunHandle
    {
        return new RunHandle($run instanceof RunModel ? $run : RunModel::query()->findOrFail($run));
    }

    /**
     * Give a model a stake in a run.
     *
     * No user, team or customer tables ship with this package: the host app
     * decides what those are, and the hierarchy between them lives there.
     */
    public function addOwner(RunModel $run, Model $owner, string $role = 'owner'): void
    {
        $this->starter->addOwner($run, $owner, $role);
    }

    /**
     * Deliver a signal to a run.
     *
     * Accepted by any non-terminal run — pending, running, or waiting. A signal
     * that arrives before the flow reaches its wait is held, not lost.
     *
     * @throws CannotSignalTerminalRunException if the run has finished
     */
    public function signal(RunModel $run, string $name, mixed $payload = null, ?string $idempotencyKey = null): SignalModel
    {
        return $this->engine->deliverSignal($run, $name, $payload, $idempotencyKey);
    }

    /**
     * Deliver a signal, treating a finished run as a no-op.
     *
     * Use this when losing a race with the run's own completion is expected
     * rather than exceptional.
     */
    public function signalIfRunning(RunModel $run, string $name, mixed $payload = null, ?string $idempotencyKey = null): bool
    {
        if ($run->status->isFinished()) {
            return false;
        }

        try {
            $this->engine->deliverSignal($run, $name, $payload, $idempotencyKey);
        } catch (CannotSignalTerminalRunException) {
            // The run finished between the check and the write.
            return false;
        }

        return true;
    }

    /**
     * Cancel a run that has not finished.
     */
    public function cancel(RunModel $run, ?string $reason = null): RunModel
    {
        if ($run->status->isFinished()) {
            return $run;
        }

        $run->update([
            'status' => RunStatus::Cancelled,
            'error' => $reason === null ? $run->error : ['message' => $reason],
            'finished_at' => now(),
        ]);

        $this->settler->settleRun((string) $run->getKey());

        return $run->refresh();
    }

    /**
     * Retry a failed run from where it failed, or wake one that stalled.
     *
     * The steps that failed get a fresh set of attempts; completed steps are
     * not run again.
     *
     * @throws CannotRetryRunException when the run was rolled back
     */
    public function retry(RunModel $run): RunModel
    {
        return $this->retrier->retry($run);
    }

    /**
     * The catalogue of channels, configured and stored.
     */
    public function channels(): ChannelRegistry
    {
        return $this->channels;
    }

    /**
     * The streams subscribers follow: register one, touch a snapshot
     * stream's subjects when they may have changed, or publish to an append
     * stream.
     */
    public function streams(): Streams
    {
        return $this->streams;
    }

    /**
     * The transports channels send through. extend() adds one.
     */
    public function transports(): TransportManager
    {
        return $this->transports;
    }

    /**
     * Queue a message to go out through an outbound channel.
     *
     * The message is checked and recorded in the ledger, a run is queued to
     * send it, and the receipt names both. A receipt means accepted, never
     * delivered: the run retries a failed send, and the outcome is written
     * on the message (`sent_at`, `status_code`, `error`).
     *
     * Channels carry JSON only: an array is encoded, and a string or stream
     * must already be JSON (NonJsonPayloadException otherwise, with nothing
     * recorded). The same idempotency key on a channel is one message and
     * one run, however often it is sent. Inside a database transaction the
     * run starts when it commits, and nothing is sent if it rolls back.
     *
     * @param  OutboundMessage|array<int|string, mixed>|string  $message
     */
    public function send(string $channel, OutboundMessage|array|string $message): Receipt
    {
        $message = match (true) {
            $message instanceof OutboundMessage => $message,
            is_array($message) => OutboundMessage::json($message),
            default => new OutboundMessage(body: $message),
        };

        return $this->outgoing->accept($channel, $message);
    }

    /**
     * Say what came of an outbound message its channel's flow sent itself.
     *
     * For a flow that sends with an action of its own instead of
     * `$this->deliver()`, such as one built on a vendor's client. Call it from
     * that action, with the flow's `messageId()`: once per attempt, and throw
     * after reporting a failure so that the step is retried. The outcome is
     * written on the message as a transport's is. A message that got across
     * stays sent.
     *
     * @param  int|null  $durationMs  How long the attempt took, when known.
     *
     * @throws MessageRefusedException when it is not an outbound message in the ledger
     */
    public function report(string $messageId, TransportResult $result, ?int $durationMs = null): MessageModel
    {
        return $this->outgoing->report($messageId, $result, $durationMs);
    }

    /**
     * An HTTP client whose traffic is recorded against a channel.
     *
     * Pass the run and step so each call is traceable to the work that made it.
     */
    public function http(string $channel, ?string $runId = null, ?string $stepId = null): PendingRequest
    {
        return $this->outbound->client($channel, $runId, $stepId);
    }

    /**
     * Record egress the HTTP middleware cannot see — a file drop, an SFTP put,
     * a message published to another system.
     *
     * @param  array<string, mixed>|null  $headers
     */
    public function record(
        string $channel,
        string $endpoint,
        ?string $body = null,
        string $transport = 'file',
        Direction $direction = Direction::Outbound,
        ?string $runId = null,
        ?array $headers = null,
    ): MessageModel {
        return $this->messages->record(
            direction: $direction,
            channel: $channel,
            transport: $transport,
            endpoint: $endpoint,
            body: $body,
            runId: $runId,
            headers: $headers,
        );
    }

    /**
     * Read a recorded message body back from the ledger.
     */
    public function body(MessageModel $message): ?string
    {
        return $this->messages->body($message);
    }

    /**
     * Stream a finished batch's items without holding them in memory.
     *
     * @return LazyCollection<int, BatchItemModel>
     */
    public function batchItems(string $batchId): LazyCollection
    {
        return BatchItemModel::query()
            ->where('batch_id', $batchId)
            ->orderBy('id')
            ->lazyById(1000);
    }

    /**
     * Read a run's result, from the inline column or the artifact disk.
     */
    public function result(RunModel $run): mixed
    {
        return $this->payloads->get($run->result, $run->result_artifact_id);
    }
}
