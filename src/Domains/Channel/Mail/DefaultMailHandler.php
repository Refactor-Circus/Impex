<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Mail;

use Illuminate\Contracts\Mail\Mailable as MailableContract;
use Illuminate\Mail\Mailable;
use RefactorCircus\Impex\Domains\Channel\Contracts\MailHandler;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Subscription\Mail\SubscriptionDigestMail;

/**
 * The mail of a channel that names no handler: a subscription delivery
 * (`stream` and `events`) as its digest, anything else as the JSON itself,
 * pretty-printed, with the channel's `subject` (its name when unset).
 */
final class DefaultMailHandler implements MailHandler
{
    public function build(array $payload, ChannelConfig $channel): MailableContract
    {
        if (is_string($payload['stream'] ?? null) && is_array($payload['events'] ?? null)) {
            /** @var list<array<string, mixed>> $events */
            $events = array_values(array_filter($payload['events'], is_array(...)));

            return new SubscriptionDigestMail($payload['stream'], $events);
        }

        $subject = $channel->option('subject');

        return (new Mailable)
            ->subject(is_string($subject) && $subject !== '' ? $subject : $channel->name)
            ->html('<pre>'.e(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)).'</pre>');
    }
}
