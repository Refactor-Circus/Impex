<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Services;

use Illuminate\Contracts\Debug\ExceptionHandler;
use RefactorCircus\Impex\Domains\Artifact\Models\ArtifactModel;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Events\RunCompleted;
use RefactorCircus\Impex\Domains\Run\Events\RunFailed;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use Throwable;

/**
 * Applies a channel's body policy to an outbound message once the work on it
 * is over.
 *
 * Until then the ledger holds the body whatever the policy, because the
 * queued send reads it from there. What is needed only to send it (the
 * envelope) goes too, except on a failed message that keeps its body: that
 * one can still be retried or replayed as it was.
 */
final class MessageSettler
{
    public function __construct(
        private readonly ChannelRegistry $channels,
        private readonly MessageRecorder $recorder,
        private readonly ExceptionHandler $exceptions,
    ) {}

    public function handle(RunCompleted|RunFailed $event): void
    {
        $this->settleRun($event->runId);
    }

    /**
     * Settle the outbound message a finished run was started by, if any.
     */
    public function settleRun(string $runId): void
    {
        $message = MessageModel::query()
            ->where('started_run_id', $runId)
            ->where('direction', Direction::Outbound)
            ->first();

        if (! $message instanceof MessageModel) {
            return;
        }

        $run = RunModel::query()->find($runId);

        // Runs are pruned on their own schedule, so a message that never got
        // as far as its transport says itself why.
        if ($run?->status === RunStatus::Failed && $message->sent_at === null && $message->error === null) {
            $message->update(['error' => $run->error ?? ['message' => 'The run that was to send it failed.']]);
        }

        $this->settle($message, $message->error !== null || $run?->status === RunStatus::Failed);
    }

    public function settle(MessageModel $message, bool $failed): void
    {
        $keep = $this->channels->bodyPolicy($message->channel)->keeps($failed);

        if (! $keep) {
            $artifactId = $message->body_artifact_id;

            $this->recorder->forgetBody($message);

            if ($artifactId !== null) {
                $this->deleteArtifact($artifactId);
            }

            return;
        }

        if (! $failed) {
            $this->recorder->forgetEnvelope($message);
        }
    }

    /**
     * Reported rather than thrown: the message no longer points at it, and
     * its retention removes it in the end.
     */
    private function deleteArtifact(string $id): void
    {
        try {
            ArtifactModel::query()->find($id)?->discard();
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }
    }
}
