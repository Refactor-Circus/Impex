<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Transports;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Mail\Factory as Mail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\SentMessage;
use RefactorCircus\Impex\Domains\Channel\Contracts\MailHandler;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Channel\Mail\DefaultMailHandler;
use RefactorCircus\Impex\Domains\Channel\Support\ValidatingStream;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Sends mail through one of the application's mailers, built from the
 * message's JSON payload by the channel's mail handler.
 *
 * Options: `handler`, a MailHandler class (DefaultMailHandler when unset),
 * `mailer` (the default mailer when unset), `to`, the recipients when a
 * message names none, and `subject`, which DefaultMailHandler uses. The
 * ledger records the JSON payload, not the MIME message, so a replay goes
 * back through the handler; the mail's To, Subject and Message-ID are kept
 * as headers when the channel's `store_headers` asks for them.
 */
final class MailTransport implements Transport
{
    public function __construct(
        private readonly Mail $mail,
        private readonly MessageRecorder $recorder,
        private readonly Container $container,
    ) {}

    public function send(ChannelConfig $channel, OutboundMessage $message): Receipt
    {
        $to = $this->recipients($channel, $message);
        $mailer = $this->mail->mailer(is_string($channel->option('mailer')) ? $channel->option('mailer') : null);
        $startedAt = microtime(true);
        $sent = null;
        $error = null;
        $headers = ['content-type' => 'application/json'];

        $body = $message->body;

        try {
            if ($message->stream instanceof ValidatingStream) {
                $body = $message->stream->getContents();
            }

            $mailable = $this->handler($channel)->build($this->payload((string) $body), $channel);

            if ($to === [] && ! ($mailable instanceof Mailable && $mailable->to !== [])) {
                throw ChannelUnavailableException::missingOption($channel->name, 'to');
            }

            $sent = $to === [] ? $mailer->send($mailable) : $mailer->to($to)->send($mailable);
            $headers = [...$headers, ...$this->mailHeaders($sent)];
        } catch (NonJsonPayloadException $e) {
            $error = ['message' => $e->getMessage(), 'class' => $e::class, 'offset' => $e->offset];
        } catch (Throwable $e) {
            $error = ['message' => $e->getMessage(), 'class' => $e::class];
        }

        $recorded = $this->recorder->record(
            direction: Direction::Outbound,
            channel: $channel->name,
            transport: 'mail',
            endpoint: 'mailto:'.implode(',', $to),
            body: $message->stream instanceof ValidatingStream ? null : $body,
            headers: $this->recorder->filterHeaders($headers, $channel->storeHeaders),
            runId: $message->link('run_id'),
            stepId: $message->link('step_id'),
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            error: $error,
            deliveryId: $message->link('delivery_id'),
            streamed: $message->stream instanceof ValidatingStream ? $message->stream->recorded() : null,
        );

        return new Receipt(
            successful: $error === null,
            messageId: (string) $recorded->getKey(),
            durationMs: $recorded->duration_ms,
            error: $error,
        );
    }

    /**
     * The channel's mail handler: `options.handler` when it names a
     * MailHandler, DefaultMailHandler when unset. Any other class is refused
     * rather than resolved, since a stored channel's options come from an
     * API caller.
     */
    private function handler(ChannelConfig $channel): MailHandler
    {
        $class = $channel->option('handler');

        if ($class === null || $class === '') {
            return $this->container->make(DefaultMailHandler::class);
        }

        if (! is_string($class) || ! is_a($class, MailHandler::class, true)) {
            throw ChannelUnavailableException::invalidMailHandler($channel->name);
        }

        return $this->container->make($class);
    }

    /**
     * The payload a handler builds from: the JSON document decoded, or for
     * NDJSON the list of its values.
     *
     * @return array<int|string, mixed>
     */
    private function payload(string $body): array
    {
        if (json_validate($body)) {
            $payload = json_decode($body, true);

            return is_array($payload) ? $payload : ['value' => $payload];
        }

        $lines = array_filter(array_map(trim(...), explode("\n", $body)), fn (string $line): bool => $line !== '');

        return array_values(array_map(fn (string $line): mixed => json_decode($line, true), $lines));
    }

    /**
     * The sent mail's To, Subject and Message-ID, for `store_headers`.
     *
     * @return array<string, string>
     */
    private function mailHeaders(?SentMessage $sent): array
    {
        $original = $sent?->getOriginalMessage();

        if ($sent === null || ! $original instanceof Email) {
            return [];
        }

        return array_filter([
            'to' => implode(', ', array_map(fn (Address $address): string => $address->getAddress(), $original->getTo())),
            'subject' => (string) $original->getSubject(),
            'message-id' => $sent->getMessageId(),
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * @return array<int, string>
     */
    private function recipients(ChannelConfig $channel, OutboundMessage $message): array
    {
        $to = $message->endpoint ?? $channel->option('to');

        $recipients = is_array($to) ? $to : array_map('trim', explode(',', (string) $to));

        /** @var array<int, string> $recipients */
        $recipients = array_values(array_filter($recipients, fn (mixed $address): bool => is_string($address) && $address !== ''));

        return $recipients;
    }
}
