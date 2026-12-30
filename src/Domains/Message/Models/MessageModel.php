<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Database\Factories\MessageFactory;
use RefactorCircus\Impex\Domains\Artifact\Models\ArtifactModel;
use RefactorCircus\Impex\Domains\Channel\Contracts\MessageBuilder;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * @property string $id
 * @property string|null $run_id The run that caused it.
 * @property string|null $started_run_id The run it started.
 * @property string|null $step_id
 * @property Direction $direction
 * @property string $channel
 * @property string $transport
 * @property string $endpoint
 * @property string|null $method
 * @property int|null $status_code
 * @property array<string, mixed>|null $headers
 * @property string|null $delivery_id
 * @property string|null $body
 * @property string|null $body_artifact_id
 * @property string|null $body_preview
 * @property string $body_encoding
 * @property string|null $body_sha256
 * @property int $bytes
 * @property bool|null $signature_valid
 * @property int|null $duration_ms
 * @property array<string, mixed>|null $error
 * @property string|null $idempotency_key
 * @property string|null $replayed_from_id
 * @property string|null $replayed_by_type
 * @property string|null $replayed_by_id
 * @property bool $body_edited
 * @property array<string, mixed>|null $envelope
 * @property class-string<MessageBuilder>|null $builder Builds what it sends from its body.
 * @property string|null $response_preview
 * @property Carbon|null $sent_at When its transport got it across.
 * @property Carbon $occurred_at
 */
final class MessageModel extends Model
{
    /**
     * The full body is read through Impex::body(), which decodes it; listings
     * carry the preview. The envelope may hold secrets.
     *
     * @var list<string>
     */
    protected $hidden = ['body', 'envelope'];

    use DispatchesModelEvents;

    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    use HasUlids;

    // Safe to mass prune: a message owns no external resource. Its body lives
    // on an Artifact, which prunes itself and deletes its own object.
    use MassPrunable;

    public function getTable(): string
    {
        return Tables::name('messages');
    }

    protected $fillable = [
        'run_id',
        'started_run_id',
        'step_id',
        'direction',
        'channel',
        'transport',
        'endpoint',
        'method',
        'status_code',
        'headers',
        'delivery_id',
        'body',
        'body_artifact_id',
        'body_preview',
        'body_encoding',
        'body_sha256',
        'bytes',
        'signature_valid',
        'duration_ms',
        'error',
        'idempotency_key',
        'replayed_from_id',
        'replayed_by_type',
        'replayed_by_id',
        'body_edited',
        'envelope',
        'builder',
        'response_preview',
        'sent_at',
        'occurred_at',
    ];

    /**
     * The run that caused the message, when a run did.
     *
     * @return BelongsTo<RunModel, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(RunModel::class, 'run_id');
    }

    /**
     * The run the message started: its channel's flow, or the built-in send.
     *
     * @return BelongsTo<RunModel, $this>
     */
    public function startedRun(): BelongsTo
    {
        return $this->belongsTo(RunModel::class, 'started_run_id');
    }

    /**
     * Messages caused or started by a run the given model owns.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeWhereRunOwnedBy(Builder $query, Model $owner): void
    {
        $owned = function (Builder $runs) use ($owner): void {
            /** @var Builder<RunModel> $runs */
            $runs->whereOwnedBy($owner);
        };

        $query->where(function (Builder $messages) use ($owned): void {
            $messages->whereHas('run', $owned)->orWhereHas('startedRun', $owned);
        });
    }

    /**
     * @return BelongsTo<ArtifactModel, $this>
     */
    public function bodyArtifact(): BelongsTo
    {
        return $this->belongsTo(ArtifactModel::class, 'body_artifact_id');
    }

    /**
     * The message this one replays, when it is a replay.
     *
     * @return BelongsTo<MessageModel, $this>
     */
    public function replayedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replayed_from_id');
    }

    /**
     * Whether the crossing failed: an error, an answer of 400 or more, a
     * signature that did not check out, or a run it started that failed. One
     * whose run is still going has not failed, whatever its last attempt ran
     * into. A failed message is the one an operator replays.
     */
    public function failed(): bool
    {
        $status = $this->startedRun?->status;

        if ($status !== null && ! $status->isFinished()) {
            return false;
        }

        if ($this->error !== null || ($this->status_code !== null && $this->status_code >= 400) || $this->signature_valid === false) {
            return true;
        }

        return $status === RunStatus::Failed;
    }

    /**
     * @return Builder<MessageModel>
     */
    public function prunable(): Builder
    {
        /** @var int $days */
        $days = config('impex.retention.messages_days', 90);

        return $this->newQuery()->where('occurred_at', '<=', Carbon::now()->subDays($days));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => Direction::class,
            'headers' => 'array',
            'error' => 'array',
            'bytes' => 'integer',
            'status_code' => 'integer',
            'duration_ms' => 'integer',
            'signature_valid' => 'boolean',
            'body_edited' => 'boolean',
            'envelope' => 'encrypted:array',
            'sent_at' => 'datetime',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function newFactory(): MessageFactory
    {
        return MessageFactory::new();
    }
}
