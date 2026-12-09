<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Transports;

use GuzzleHttp\Psr7\StreamWrapper;
use Illuminate\Contracts\Filesystem\Factory as Filesystem;
use Illuminate\Contracts\Filesystem\Filesystem as Disk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Channel\Support\ValidatingStream;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use Throwable;

/**
 * Writes to a disk: a drop folder, an SFTP or S3 bucket a partner reads.
 *
 * Options: `disk` (the default disk when unset) and `path`, which may use
 * {id}, {date} and {time}. A message's endpoint, when set, is the path. A
 * streamed message is written to a temporary path and moved into place once
 * it was all JSON.
 */
final class FileTransport implements Transport
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly MessageRecorder $recorder,
    ) {}

    public function send(ChannelConfig $channel, OutboundMessage $message): Receipt
    {
        $disk = is_string($channel->option('disk')) ? $channel->option('disk') : null;
        $template = $message->endpoint ?? (is_string($channel->option('path')) ? $channel->option('path') : null)
            ?? throw ChannelUnavailableException::missingOption($channel->name, 'path');
        $path = $this->path($template, $message->id ?? (string) Str::ulid());
        $startedAt = microtime(true);
        $error = null;

        $stream = $message->stream instanceof ValidatingStream ? $message->stream : null;

        try {
            $storage = $this->filesystem->disk($disk);
            $written = $stream === null
                ? $storage->put($path, (string) $message->body)
                : $this->writeStream($storage, $path, $stream);

            if ($written === false) {
                $error = $stream?->failure() === null
                    ? ['message' => sprintf('The disk refused the write to [%s].', $path)]
                    : $this->invalid($stream);
            }
        } catch (Throwable $e) {
            $error = $stream?->failure() === null
                ? ['message' => $e->getMessage(), 'class' => $e::class]
                : $this->invalid($stream);
        }

        $recorded = $this->recorder->record(
            direction: Direction::Outbound,
            channel: $channel->name,
            transport: 'file',
            endpoint: sprintf('%s://%s', $disk ?? 'default', $path),
            body: $message->body,
            runId: $message->link('run_id'),
            stepId: $message->link('step_id'),
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            error: $error,
            deliveryId: $message->link('delivery_id'),
            streamed: $stream?->recorded(),
        );

        return new Receipt(
            successful: $error === null,
            messageId: (string) $recorded->getKey(),
            durationMs: $recorded->duration_ms,
            error: $error,
        );
    }

    /**
     * A stream is written to a temporary path beside the target and moved
     * into place only once it was all JSON, so an invalid stream never leaves
     * a partial file where the partner reads.
     */
    private function writeStream(Disk $storage, string $path, ValidatingStream $stream): bool
    {
        $partial = $path.'.'.Str::lower((string) Str::ulid()).'.part';

        try {
            $written = $storage->writeStream($partial, StreamWrapper::getResource($stream));
            $stream->drain();

            if ($written === false || $stream->failure() !== null) {
                return false;
            }

            if ($storage->exists($path)) {
                $storage->delete($path);
            }

            return $storage->move($partial, $path);
        } finally {
            if ($storage->exists($partial)) {
                $storage->delete($partial);
            }
        }
    }

    /**
     * @return array{message: string, class: string, offset: int|null}
     */
    private function invalid(ValidatingStream $stream): array
    {
        $failure = $stream->failure();

        return ['message' => (string) $failure?->getMessage(), 'class' => NonJsonPayloadException::class, 'offset' => $failure?->offset];
    }

    private function path(string $template, string $id): string
    {
        $now = Carbon::now();

        return strtr($template, [
            '{id}' => $id,
            '{date}' => $now->format('Y-m-d'),
            '{time}' => $now->format('His'),
        ]);
    }
}
