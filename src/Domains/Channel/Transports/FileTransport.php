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
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Channel\Support\ValidatingStream;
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
    public function __construct(private readonly Filesystem $filesystem) {}

    public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
    {
        return sprintf('%s://%s', $this->disk($channel) ?? 'default', $this->path($channel, $message));
    }

    public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
    {
        $path = $this->path($channel, $message);
        $endpoint = sprintf('%s://%s', $this->disk($channel) ?? 'default', $path);
        $stream = $message->stream instanceof ValidatingStream ? $message->stream : null;

        try {
            $storage = $this->filesystem->disk($this->disk($channel));
            $written = $stream === null
                ? $storage->put($path, (string) $message->body)
                : $this->writeStream($storage, $path, $stream);

            $error = $written === false ? sprintf('The disk refused the write to [%s].', $path) : null;
        } catch (Throwable $e) {
            $error = $e;
        }

        $error = $stream?->failure() ?? $error;

        return $error === null
            ? TransportResult::sent(endpoint: $endpoint)
            : TransportResult::failed($error, endpoint: $endpoint);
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

    private function disk(ChannelConfig $channel): ?string
    {
        $disk = $channel->option('disk');

        return is_string($disk) ? $disk : null;
    }

    private function path(ChannelConfig $channel, OutboundMessage $message): string
    {
        $option = $channel->option('path');
        $template = $message->endpoint ?? (is_string($option) ? $option : null)
            ?? throw ChannelUnavailableException::missingOption($channel->name, 'path');
        $now = Carbon::now();

        return strtr($template, [
            // The same on every attempt.
            '{id}' => $message->id ?? $message->link('message_id') ?? (string) Str::ulid(),
            '{date}' => $now->format('Y-m-d'),
            '{time}' => $now->format('His'),
        ]);
    }
}
