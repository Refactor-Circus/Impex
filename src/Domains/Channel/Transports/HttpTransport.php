<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Transports;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use RefactorCircus\Impex\Domains\Channel\Contracts\Signer;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Channel\Support\EndpointGuard;
use RefactorCircus\Impex\Domains\Channel\Support\ValidatingStream;
use Throwable;

/**
 * Sends over HTTP: webhooks, API calls, feed uploads.
 *
 * Options: `url`, `method` (POST), `headers`, `timeout`, `connect_timeout`,
 * `gzip`, `signer` (a Signer class; used whenever the channel has a secret),
 * `guard` (forces the endpoint guard on a channel the application owns).
 *
 * A response outside 2xx and a request that never got one — a timeout, a
 * refused connection — are both returned as a failed result rather than
 * thrown. An answer that refuses the payload itself (400, 413, 415, 422) is
 * not worth sending again; every other failure is.
 */
final class HttpTransport implements Transport
{
    /**
     * The answers that say the payload will never do.
     */
    private const array REFUSED = [400, 413, 415, 422];

    public function __construct(
        private readonly Http $http,
        private readonly EndpointGuard $guard,
        private readonly Config $config,
        private readonly Container $container,
    ) {}

    public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
    {
        return $message->endpoint ?? $this->string($channel->option('url'))
            ?? throw ChannelUnavailableException::missingOption($channel->name, 'url');
    }

    public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
    {
        $url = $this->endpoint($channel, $message);
        $method = strtoupper($message->method ?? $this->string($channel->option('method')) ?? 'POST');
        // The same on every attempt, so the other side can tell a retry from
        // a new message.
        $id = $message->id ?? 'msg_'.($message->link('message_id') ?? Str::ulid());
        $body = $message->body ?? '';

        $headers = [...$this->headers($channel), ...$message->headers];
        $headers = [...$headers, ...$this->signature($channel, $id, $body)];

        $wire = $body;
        $stream = $message->stream instanceof ValidatingStream ? $message->stream : null;

        if ($stream === null && $body !== '' && $channel->option('gzip') === true) {
            $wire = (string) gzencode($body);
            $headers['Content-Encoding'] = 'gzip';
        }

        $status = null;
        $error = null;
        $response = null;

        try {
            $request = $this->http
                ->withHeaders($headers)
                ->timeout($this->seconds($channel, 'timeout'))
                ->connectTimeout($this->seconds($channel, 'connect_timeout'));

            if ($this->guarded($channel)) {
                $request = $request->withOptions(['curl' => [CURLOPT_RESOLVE => [
                    $this->guard->resolve($url, $this->config->get('impex.outbound.allow_insecure') === true),
                ]]]);
            }

            $contentType = $headers['Content-Type'] ?? 'application/json';
            $request = $request->withBody($stream ?? $wire, $contentType);

            $answer = $request->send($method, $url);
            $status = $answer->status();
            $response = $this->preview($answer);

            if (! $answer->successful()) {
                $error = ['message' => sprintf('The endpoint answered %d.', $status), 'response' => $response];
            }
        } catch (Throwable $e) {
            // An unsafe endpoint lands here too: a failed result, like any
            // other send that could not go out.
            $error = $e;
        }

        // A stream that stopped being JSON aborted the upload; that is the
        // error, whatever the client made of it.
        $error = $stream?->failure() ?? $error;

        return $error === null
            ? TransportResult::sent($status, $response, method: $method, headers: $headers)
            : TransportResult::failed($error, $status, $response, ! in_array($status, self::REFUSED, true), method: $method, headers: $headers);
    }

    /**
     * @return array<string, string>
     */
    private function headers(ChannelConfig $channel): array
    {
        $headers = $channel->option('headers', []);

        /** @var array<string, string> $headers */
        $headers = is_array($headers) ? $headers : [];

        return $headers;
    }

    /**
     * @return array<string, string>
     */
    private function signature(ChannelConfig $channel, string $id, string $body): array
    {
        if ($channel->secrets() === []) {
            return [];
        }

        $class = $this->string($channel->option('signer')) ?? $this->string($this->config->get('impex.outbound.signer'));

        if ($class === null) {
            return [];
        }

        $signer = $this->container->make($class);

        return $signer instanceof Signer ? $signer->sign($channel, $id, time(), $body) : [];
    }

    /**
     * A subscriber's own endpoint is always guarded; one the application
     * defines is trusted unless its options ask for the guard, or the guard
     * is switched off altogether, as a test suite does.
     */
    private function guarded(ChannelConfig $channel): bool
    {
        if ($this->config->get('impex.outbound.guard', true) === false) {
            return false;
        }

        return $channel->isOwned() || $channel->option('guard') === true;
    }

    private function seconds(ChannelConfig $channel, string $option): int
    {
        $value = $channel->option($option) ?? $this->config->get('impex.outbound.'.$option);

        return is_numeric($value) ? (int) $value : 10;
    }

    private function preview(Response $response): ?string
    {
        $body = $response->body();

        if ($body === '') {
            return null;
        }

        /** @var int $length */
        $length = $this->config->get('impex.messages.preview_bytes', 2048);

        return mb_strcut($body, 0, $length);
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
