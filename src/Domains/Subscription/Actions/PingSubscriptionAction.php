<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Subscription\Actions;

use Illuminate\Support\Str;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Impex\Domains\Message\Services\OutboundProcessor;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionPingedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionPingingActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Exceptions\SubscriptionException;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;
use RefactorCircus\Impex\Domains\Subscription\Services\Dispatcher;

final class PingSubscriptionAction
{
    public function __construct(
        private readonly Dispatcher $dispatcher,
        private readonly OutboundProcessor $outbound,
    ) {}

    /**
     * Queue an empty, signed `ping` to the subscription's endpoint, so a
     * subscriber can check their receiver before real events arrive. How it
     * went is on the message the receipt names.
     */
    public function execute(SubscriptionModel $subscription): Receipt
    {
        SubscriptionPingingActionEvent::dispatch($subscription);

        if (! $subscription->pushes()) {
            throw SubscriptionException::notPushed($subscription->id);
        }

        $receipt = $this->outbound->accept($this->dispatcher->channel($subscription), OutboundMessage::json(
            $this->dispatcher->envelope($subscription, [], 'ping'),
            id: 'ping.'.strtolower((string) Str::ulid()),
        ));

        SubscriptionPingedActionEvent::dispatch($subscription, $receipt);

        return $receipt;
    }
}
