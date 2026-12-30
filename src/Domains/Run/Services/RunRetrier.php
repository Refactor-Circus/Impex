<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Services;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Impex\Domains\Batch\Services\BatchRunner;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\StepPhase;
use RefactorCircus\Impex\Domains\Run\Enums\StepStatus;
use RefactorCircus\Impex\Domains\Run\Enums\StepType;
use RefactorCircus\Impex\Domains\Run\Exceptions\CannotRetryRunException;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Models\RunStepModel;

/**
 * Picks a failed run up where it failed.
 *
 * The steps that failed get a fresh set of attempts and are queued again;
 * completed steps keep their recorded results and never run twice. Without
 * this a retry would replay straight into the recorded failure and fail
 * again. A run that rolled back is refused: its completed steps describe work
 * that has been undone.
 */
final class RunRetrier
{
    public function __construct(
        private readonly JobRouter $jobs,
        private readonly EngineOptions $options,
        private readonly BatchRunner $batches,
    ) {}

    /**
     * @throws CannotRetryRunException
     */
    public function retry(RunModel $run): RunModel
    {
        DB::transaction(function () use ($run): void {
            $current = RunModel::query()->whereKey($run->getKey())->lockForUpdate()->firstOrFail();

            if ($current->status === RunStatus::Failed) {
                $this->reopen($current);
            }

            // Runs that merely stalled only need looking at again.
            DB::afterCommit(fn () => $this->jobs->drive($current));
        });

        return $run->refresh();
    }

    private function reopen(RunModel $run): void
    {
        if ($run->steps()->where('phase', StepPhase::Rollback)->exists()) {
            throw CannotRetryRunException::rolledBack((string) $run->getKey());
        }

        $run->update([
            'status' => RunStatus::Running,
            'error' => null,
            'finished_at' => null,
            // A deadline that already passed would fail the run again on the
            // next sweep.
            'expires_at' => $run->expires_at?->isPast() === true ? $this->options->defaultRunDeadline() : $run->expires_at,
        ]);

        // A child step whose run was never created, because its flow is not
        // registered, say. The replay records it again and starts the child.
        $run->forwardSteps()
            ->where('type', StepType::Child)
            ->where('status', StepStatus::Pending)
            ->get()
            ->reject(fn (RunStepModel $step): bool => $run->children()->where('parent_sequence', $step->sequence)->exists())
            ->each(fn (RunStepModel $step): ?bool => $step->delete());

        foreach ($run->forwardSteps()->where('status', StepStatus::Failed)->get() as $step) {
            $this->reset($run, $step);
        }
    }

    private function reset(RunModel $run, RunStepModel $step): void
    {
        // The error stays: it says what each earlier attempt ran into.
        $step->update([
            'status' => StepStatus::Pending,
            'attempts' => 0,
            'resumptions' => 0,
            'lease_token' => null,
            'leased_until' => null,
            'expires_at' => $step->expires_at === null ? null : $this->options->defaultStepDeadline(),
            'completed_at' => null,
        ]);

        match (true) {
            $step->type->isExecutable() => DB::afterCommit(fn () => $this->jobs->step($run, $step)),
            $step->type === StepType::Batch => $this->batches->retry($run, $step),
            $step->type === StepType::Child => $this->retryChild($run, $step),
            default => null,
        };
    }

    private function retryChild(RunModel $run, RunStepModel $step): void
    {
        $child = $run->children()->where('parent_sequence', $step->sequence)->latest('id')->first();

        if (! $child instanceof RunModel || ($child->status->isFinished() && $child->status !== RunStatus::Failed)) {
            throw CannotRetryRunException::child((string) $run->getKey(), $step->name);
        }

        $this->retry($child);
    }
}
