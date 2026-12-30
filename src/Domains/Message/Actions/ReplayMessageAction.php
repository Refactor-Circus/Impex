<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Message\Data\MessageBody;
use RefactorCircus\Impex\Domains\Message\Data\ReplayMessageData;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Events\MessageReplayedActionEvent;
use RefactorCircus\Impex\Domains\Message\Events\MessageReplayingActionEvent;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Message\Services\ChannelFlows;
use RefactorCircus\Impex\Domains\Message\Services\InboundProcessor;
use RefactorCircus\Impex\Domains\Message\Services\MessageBodies;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Impex\Domains\Message\Services\OutboundProcessor;
use RefactorCircus\Impex\Domains\Message\Support\BodyDiff;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Replays a ledger message, unchanged or with an edited body, through the
 * path the original took.
 *
 * Inbound, the body is recorded on its channel and fed to the channel's
 * flow exactly as a webhook is (`InboundProcessor`), which starts a new run.
 * Outbound, it is queued to be sent again as any send is
 * (`OutboundProcessor`), with the channel's headers, signing, endpoint guard
 * and retries. Either way the original is never changed: the
 * replay is a new message that names it (`replayed_from_id`), who replayed it
 * and whether its body was edited.
 *
 * Which messages a caller may replay - failed ones, or any - is the policy's
 * (`impex.messages.replay`, `impex.messages.replay-any`); what can be replayed
 * at all is this action's.
 */
final class ReplayMessageAction
{
    public function __construct(
        private readonly ChannelRegistry $channels,
        private readonly OutboundProcessor $outbound,
        private readonly ChannelFlows $flows,
        private readonly MessageRecorder $recorder,
        private readonly MessageBodies $bodies,
        private readonly InboundProcessor $inbound,
        private readonly PackageRegistry $packages,
    ) {}

    /**
     * @param  Model|null  $actor  Who replays it, recorded on the replay.
     */
    public function execute(MessageModel $message, ReplayMessageData $data = new ReplayMessageData, ?Model $actor = null): MessageModel
    {
        MessageReplayingActionEvent::dispatch($message, $data, $actor);

        [$replay, $diff] = $this->perform($message, $data, $actor);

        MessageReplayedActionEvent::dispatch($message, $replay, $diff, $actor);

        return $replay;
    }

    /**
     * @return array{0: MessageModel, 1: array{lines_added: int, lines_removed: int, bytes_before: int, bytes_after: int, sha256_before: string, sha256_after: string}}
     */
    private function perform(MessageModel $message, ReplayMessageData $data, ?Model $actor): array
    {
        if (! $this->packages->get('impex')->flag('messages.replay.enabled', true)) {
            throw ValidationException::withMessages(['message' => 'Replaying messages is switched off.']);
        }

        $channel = $this->channel($message);
        $original = $this->original($message);
        $body = $data->body ?? $original->content ?? '';

        // Channels carry JSON only, so a body from before that rule (a CSV
        // drop, a MIME mail) has no way back out.
        if (! $original->json) {
            throw ValidationException::withMessages([
                $data->body === null ? 'message' : 'body' => 'Channels carry JSON only, and this message\'s body is not JSON, so it cannot be replayed.',
            ]);
        }

        if ($data->body !== null) {
            $this->checkEdit($original, $data->body);
        }

        $replay = $message->direction === Direction::Inbound
            ? $this->replayInbound($message, $channel, $body, $data->body !== null && $data->body !== $original->content, $actor)
            : $this->replayOutbound($message, $channel, $original, $body, $data->body !== null && $data->body !== $original->content, $actor);

        return [$replay->refresh(), BodyDiff::summary($original->content ?? '', $body)];
    }

    /**
     * The channel the message crossed, still configured, active and facing
     * the same way.
     */
    private function channel(MessageModel $message): ChannelConfig
    {
        $channel = $this->channels->find($message->channel);

        if ($channel === null) {
            throw ValidationException::withMessages(['message' => sprintf('The channel [%s] is no longer configured, so the message cannot be replayed.', $message->channel)]);
        }

        if ($channel->direction !== $message->direction) {
            throw ValidationException::withMessages(['message' => sprintf('The channel [%s] is no longer %s, so the message cannot be replayed.', $channel->name, $message->direction->value)]);
        }

        if (! $channel->isActive()) {
            throw ValidationException::withMessages(['message' => sprintf('The channel [%s] is disabled.', $channel->name)]);
        }

        if ($message->direction === Direction::Inbound && ! $this->flows->any($channel)) {
            throw ValidationException::withMessages(['message' => sprintf('The channel [%s] starts no flow, so there is nothing to replay the message through.', $channel->name)]);
        }

        // Its own run may still get it across, which would send it twice.
        if ($message->direction === Direction::Outbound && $message->startedRun?->status->isFinished() === false) {
            throw ValidationException::withMessages(['message' => 'This message is still being sent. Wait for its run to finish, or cancel it first.']);
        }

        return $channel;
    }

    /**
     * The original body, which the ledger must still have.
     */
    private function original(MessageModel $message): MessageBody
    {
        $original = $this->bodies->read($message);

        return match ($original->unavailable) {
            null => $original,
            MessageBody::ARTIFACT_MISSING => throw ValidationException::withMessages(['message' => 'The artifact that held this message\'s body is gone, so it cannot be replayed.']),
            default => throw ValidationException::withMessages(['message' => 'This message\'s body was not kept (the channel\'s body policy), so it cannot be replayed.']),
        };
    }

    /**
     * An edit is valid JSON no larger than the editable limit.
     */
    private function checkEdit(MessageBody $original, string $body): void
    {
        if ($original->ndjson) {
            throw ValidationException::withMessages(['body' => 'An NDJSON body cannot be edited; replay it unchanged.']);
        }

        if (strlen($body) > $original->editableMaxBytes) {
            throw ValidationException::withMessages(['body' => sprintf('The edited body is %d bytes, over the %d-byte limit for editing.', strlen($body), $original->editableMaxBytes)]);
        }

        if (! json_validate($body)) {
            throw ValidationException::withMessages(['body' => 'The edited body is not valid JSON.']);
        }
    }

    /**
     * Recorded on the channel as the original was, then handed to the
     * channel's flow, which starts a new run.
     */
    private function replayInbound(MessageModel $message, ChannelConfig $channel, string $body, bool $edited, ?Model $actor): MessageModel
    {
        $replay = $this->recorder->record(
            direction: Direction::Inbound,
            channel: $channel->name,
            transport: $message->transport,
            endpoint: $message->endpoint,
            body: $body,
            method: $message->method,
            headers: $message->headers,
        );

        $this->link($replay, $message, $edited, $actor);

        $request = $this->inbound->requestFor($message, $body);

        if ($this->inbound->shouldProcess($channel, $request)) {
            $this->inbound->start($channel, $replay, $request);
        }

        return $replay;
    }

    /**
     * Recorded and queued to go to the endpoint the original went to. The
     * two are one transaction, so the run never finds a replay that does not
     * name its original yet.
     */
    private function replayOutbound(MessageModel $message, ChannelConfig $channel, MessageBody $original, string $body, bool $edited, ?Model $actor): MessageModel
    {
        /** @var array<string, string>|null $headers */
        $headers = $message->envelope['headers'] ?? null;

        $outgoing = new OutboundMessage(
            body: $body,
            headers: $headers ?? match (true) {
                $original->ndjson => ['Content-Type' => 'application/x-ndjson'],
                $original->contentType === null => [],
                default => ['Content-Type' => $original->contentType],
            },
            endpoint: $this->endpoint($message),
            method: $message->method,
            links: ['run_id' => $message->run_id, 'step_id' => $message->step_id],
            builder: $message->builder,
        );

        return DB::transaction(function () use ($channel, $outgoing, $message, $edited, $actor): MessageModel {
            $replay = MessageModel::query()->findOrFail($this->outbound->accept($channel, $outgoing)->messageId);

            $this->link($replay, $message, $edited, $actor);

            return $replay;
        });
    }

    /**
     * Name the original on the replay, and who replayed it.
     */
    private function link(MessageModel $replay, MessageModel $message, bool $edited, ?Model $actor): void
    {
        DB::transaction(fn (): bool => $replay->forceFill([
            'replayed_from_id' => $message->id,
            'replayed_by_type' => $actor?->getMorphClass(),
            'replayed_by_id' => $actor === null ? null : (string) $actor->getKey(),
            'body_edited' => $edited,
        ])->save());
    }

    /**
     * Where the original went, as the channel's transport takes it: a URL,
     * for a file drop the path on its disk (recorded as `disk://path`), for
     * mail its recipients (recorded as `mailto:`).
     */
    private function endpoint(MessageModel $message): string
    {
        if ($message->transport === 'file' && str_contains($message->endpoint, '://')) {
            return substr($message->endpoint, strpos($message->endpoint, '://') + 3);
        }

        if ($message->transport === 'mail') {
            return substr($message->endpoint, strlen('mailto:'));
        }

        return $message->endpoint;
    }
}
