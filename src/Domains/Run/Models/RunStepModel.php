<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Database\Factories\RunStepFactory;
use RefactorCircus\Impex\Domains\Run\Enums\StepPhase;
use RefactorCircus\Impex\Domains\Run\Enums\StepStatus;
use RefactorCircus\Impex\Domains\Run\Enums\StepType;
use RefactorCircus\Impex\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * @property string $id
 * @property string $run_id
 * @property StepPhase $phase
 * @property int $sequence
 * @property StepType $type
 * @property string $name
 * @property StepStatus $status
 * @property array<string, mixed>|null $input
 * @property string|null $input_artifact_id
 * @property array<string, mixed>|null $result
 * @property string|null $result_artifact_id
 * @property array<string, mixed>|null $error
 * @property array<string, mixed>|null $rollback
 * @property bool $undone
 * @property int $attempts
 * @property int $max_attempts
 * @property list<int>|null $backoff
 * @property array<string, mixed>|null $cursor
 * @property int $resumptions
 * @property string|null $lease_token
 * @property Carbon|null $leased_until
 * @property int|null $undoes_sequence
 * @property string|null $unit_id
 * @property Carbon|null $expires_at
 * @property Carbon|null $queued_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 */
final class RunStepModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<RunStepFactory> */
    use HasFactory;

    use HasUlids;

    public function getTable(): string
    {
        return Tables::name('run_steps');
    }

    protected $fillable = [
        'run_id',
        'phase',
        'sequence',
        'type',
        'name',
        'status',
        'input',
        'input_artifact_id',
        'result',
        'result_artifact_id',
        'error',
        'rollback',
        'undone',
        'attempts',
        'max_attempts',
        'backoff',
        'cursor',
        'resumptions',
        'lease_token',
        'leased_until',
        'undoes_sequence',
        'unit_id',
        'expires_at',
        'queued_at',
        'started_at',
        'completed_at',
    ];

    /**
     * @return BelongsTo<RunModel, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(RunModel::class, 'run_id');
    }

    /**
     * Whether this step's lease has lapsed and may be reclaimed.
     */
    public function leaseHasLapsed(): bool
    {
        return $this->leased_until === null || $this->leased_until->isPast();
    }

    /**
     * How long to wait before the next attempt, in seconds, when the step
     * sets its own waits.
     */
    public function backoffSeconds(): ?int
    {
        $waits = $this->backoff ?? [];

        return $waits === [] ? null : $waits[min(max(1, $this->attempts), count($waits)) - 1];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phase' => StepPhase::class,
            'type' => StepType::class,
            'status' => StepStatus::class,
            'sequence' => 'integer',
            'input' => 'array',
            'result' => 'array',
            'error' => 'array',
            'rollback' => 'array',
            'undone' => 'boolean',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'backoff' => 'array',
            'cursor' => 'array',
            'resumptions' => 'integer',
            'undoes_sequence' => 'integer',
            'leased_until' => 'datetime',
            'expires_at' => 'datetime',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): RunStepFactory
    {
        return RunStepFactory::new();
    }
}
