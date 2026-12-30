<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Services;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Impex\Domains\Artifact\Enums\ArtifactKind;
use RefactorCircus\Impex\Domains\Artifact\Services\PayloadStore;
use RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException;
use RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use RefactorCircus\Impex\Domains\Flow\Support\FlowArguments;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;

/**
 * Creates runs and queues their first drive.
 *
 * The run, its owners and its link to the message that started it are
 * written together, and the drive is queued only once they are committed. A
 * run started inside the caller's transaction therefore starts when that
 * transaction commits, and never when it rolls back.
 */
final class RunStarter
{
    /**
     * How long a pending run may go undriven before the sweep queues its
     * first drive again.
     */
    private const int UNDRIVEN_SECONDS = 300;

    public function __construct(
        private readonly FlowRegistry $flows,
        private readonly PayloadStore $payloads,
        private readonly JobRouter $jobs,
    ) {}

    /**
     * @param  array<int|string, mixed>  $arguments
     * @param  array<string, string>  $tags
     * @param  iterable<int|string, Model>  $owners  models keyed by role
     * @param  MessageModel|null  $message  The ledger message that starts it.
     * @param  bool  $hold  Whether a paused flow's run is created and held
     *                      until the flow is resumed, rather than refused.
     *
     * @throws DisabledFlowException when the flow is paused and the run may not be held
     */
    public function start(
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
        ?MessageModel $message = null,
        bool $hold = false,
    ): RunModel {
        $existing = $this->existing($slug, $idempotencyKey);

        if ($existing instanceof RunModel) {
            $this->link($message, $existing);

            return $existing;
        }

        // Every trigger respects a paused flow — code, channels and the
        // schedule as well as the API.
        // The override is read once: it holds both the pause and the defaults.
        $override = $this->flows->override($slug);
        $paused = ($override->enabled ?? true) === false;

        if ($paused && ! $hold) {
            throw DisabledFlowException::slug($slug);
        }

        $class = $this->flows->class($slug);
        $arguments = FlowArguments::withDefaults($class, $arguments, $override->defaults ?? []);

        try {
            return DB::transaction(function () use ($slug, $class, $arguments, $trigger, $idempotencyKey, $tags, $owners, $version, $expiresAt, $queue, $connection, $message, $override, $paused): RunModel {
                // Keys are kept rather than flattened: a caller may pass
                // arguments by name, which the engine applies as named
                // arguments, so the names have to survive into the stored
                // payload and back out on replay. A plain positional list has
                // no string keys and is unaffected.
                $stored = $this->payloads->put($arguments, ArtifactKind::Payload);

                $run = RunModel::query()->create([
                    'flow' => $slug,
                    'flow_class' => $class,
                    'status' => RunStatus::Pending,
                    'trigger' => $trigger,
                    'idempotency_key' => $idempotencyKey,
                    'flow_version' => $version ?? $this->flows->version($slug),
                    'input' => $stored['inline'],
                    'input_artifact_id' => $stored['artifact_id'],
                    'tags' => $tags === [] ? null : $tags,
                    // A held run must not expire before it is allowed to start.
                    'expires_at' => $paused ? null : $this->deadline($expiresAt),
                    // The caller's queue first (a channel's own), then the
                    // flow's override from the dashboard, then the engine
                    // default.
                    'queue' => $queue ?? $override?->queue,
                    'queue_connection' => $connection ?? $override?->queue_connection,
                ]);

                foreach ($owners as $role => $owner) {
                    $this->addOwner($run, $owner, is_string($role) ? $role : 'owner');
                }

                $this->link($message, $run);

                if (! $paused) {
                    DB::afterCommit(fn () => $this->jobs->drive($run));
                }

                return $run;
            });
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent redelivery won the insert between the lookup above
            // and this one, so its run is the run.
            $run = $this->existing($slug, $idempotencyKey) ?? throw $e;

            $this->link($message, $run);

            return $run;
        }
    }

    public function addOwner(RunModel $run, Model $owner, string $role = 'owner'): void
    {
        $run->owners()->firstOrCreate([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => (string) $owner->getKey(),
            'role' => $role,
        ]);
    }

    /**
     * Queue the first drive of runs that never got one: those held while
     * their flow was paused, once it is resumed, and those whose job was lost
     * before a worker saw it. Driving a run twice is harmless, so a busy
     * queue at worst holds one spare drive per run and window.
     *
     * @return int the number queued
     */
    public function startUndriven(int $limit = 250): int
    {
        $before = Carbon::now()->subSeconds(self::UNDRIVEN_SECONDS);

        $runs = RunModel::query()
            ->where('status', RunStatus::Pending)
            ->where('created_at', '<=', $before)
            ->where('updated_at', '<=', $before)
            ->whereNotIn('flow', FlowOverrideModel::query()->where('enabled', false)->select('slug'))
            ->orderBy('created_at')
            ->limit($limit)
            ->get();

        foreach ($runs as $run) {
            $run->touch();

            $this->jobs->drive($run);
        }

        return $runs->count();
    }

    /**
     * The run a flow already started under an idempotency key.
     *
     * Scoped to the flow, because two channels may legitimately deliver the
     * same key to different flows.
     */
    private function existing(string $slug, ?string $idempotencyKey): ?RunModel
    {
        if ($idempotencyKey === null) {
            return null;
        }

        return RunModel::query()
            ->where('flow', $slug)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    private function link(?MessageModel $message, RunModel $run): void
    {
        $message?->update(['started_run_id' => $run->getKey()]);
    }

    /**
     * Normalise a deadline given as a moment or a number of seconds.
     */
    private function deadline(DateTimeInterface|int|null $expiresAt): ?DateTimeInterface
    {
        if ($expiresAt === null) {
            /** @var int|null $default */
            $default = config('impex.deadlines.run');

            return $default === null ? null : Carbon::now()->addSeconds($default);
        }

        return is_int($expiresAt) ? Carbon::now()->addSeconds($expiresAt) : $expiresAt;
    }
}
