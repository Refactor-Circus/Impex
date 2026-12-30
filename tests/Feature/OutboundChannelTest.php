<?php

declare(strict_types=1);

use Illuminate\Contracts\Mail\Mailable as MailableContract;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Impex\Domains\Channel\Contracts\MailHandler;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Impex\Domains\Channel\Support\StandardWebhooksSigner;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Events\MessageCreatingEvent;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Impex;

beforeEach(function (): void {
    config()->set('queue.default', 'sync');
    config()->set('impex.channels', [
        'vendor-hook' => [
            'direction' => 'outbound',
            'transport' => 'http',
            'options' => ['url' => 'https://vendor.test/hooks', 'headers' => ['X-Source' => 'impex']],
            'credentials' => ['signing_secret' => 'whsec_'.base64_encode('topsecret')],
            'store_headers' => ['webhook-id'],
        ],
        'quiet-hook' => [
            'direction' => 'outbound',
            'transport' => 'http',
            'options' => ['url' => 'https://vendor.test/quiet'],
            'body_policy' => 'failures',
            'retry' => ['tries' => 2, 'backoff' => 0],
        ],
        'drop' => [
            'direction' => 'outbound',
            'transport' => 'file',
            'options' => ['disk' => 'drops', 'path' => 'out/{id}.json'],
        ],
        'ops-mail' => [
            'direction' => 'outbound',
            'transport' => 'mail',
            'options' => ['mailer' => 'array', 'to' => 'ops@example.test', 'handler' => OrderShippedHandler::class],
            'store_headers' => ['to', 'subject', 'content-type'],
        ],
        'supplier-feed' => ['direction' => 'inbound', 'signing_secret' => 'shhh'],
    ]);
});

final class OrderShippedMail extends Mailable
{
    public function __construct(public readonly string $order = '') {}

    public function build(): self
    {
        return $this->subject('Order shipped')->html('<p>'.e($this->order).' is on its way</p>');
    }
}

final class OrderShippedHandler implements MailHandler
{
    public function build(array $payload, ChannelConfig $channel): MailableContract
    {
        return new OrderShippedMail(is_string($payload['order'] ?? null) ? $payload['order'] : '');
    }
}

it('sends through an outbound channel, signs the body and records the crossing', function (): void {
    Http::fake(['vendor.test/*' => Http::response(['ok' => true], 202)]);

    $receipt = app(Impex::class)->send('vendor-hook', new OutboundMessage(
        body: '{"sku":"ABC-1"}',
        headers: ['Content-Type' => 'application/json'],
        id: 'msg_1',
    ));

    Http::assertSent(function (Request $request): bool {
        $expected = StandardWebhooksSigner::signature(
            'whsec_'.base64_encode('topsecret'),
            'msg_1',
            (int) $request->header('webhook-timestamp')[0],
            '{"sku":"ABC-1"}',
        );

        return $request->url() === 'https://vendor.test/hooks'
            && $request->header('X-Source')[0] === 'impex'
            && $request->header('webhook-id')[0] === 'msg_1'
            && $request->header('webhook-signature')[0] === 'v1,'.$expected;
    });

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    expect($message->direction)->toBe(Direction::Outbound)
        ->and($message->channel)->toBe('vendor-hook')
        ->and($message->status_code)->toBe(202)
        ->and($message->sent_at)->not->toBeNull()
        ->and($message->duration_ms)->not->toBeNull()
        ->and($message->response_preview)->toBe('{"ok":true}')
        ->and($message->started_run_id)->toBe($receipt->runId)
        ->and($message->headers)->toBe(['webhook-id' => 'msg_1'])
        ->and(app(Impex::class)->body($message))->toBe('{"sku":"ABC-1"}')
        ->and($message->body_sha256)->toBe(hash('sha256', '{"sku":"ABC-1"}'));
});

it('records an error answer on the message and keeps the body only on failure', function (): void {
    Http::fake([
        'vendor.test/quiet' => Http::sequence()
            ->push(['ok' => true], 200)
            ->push('upstream down', 503)
            ->push('upstream down', 503),
    ]);

    $ok = app(Impex::class)->send('quiet-hook', ['n' => 1]);
    $failed = app(Impex::class)->send('quiet-hook', ['n' => 2]);

    $kept = MessageModel::query()->findOrFail($failed->messageId);
    $dropped = MessageModel::query()->findOrFail($ok->messageId);

    expect($dropped->failed())->toBeFalse()
        ->and($kept->failed())->toBeTrue()
        ->and($kept->sent_at)->toBeNull()
        ->and($kept->status_code)->toBe(503)
        ->and($kept->response_preview)->toBe('upstream down');

    // Both are recorded, with size and hash; only the failure keeps its body.
    expect(app(Impex::class)->body($kept))->toBe('{"n":2}')
        ->and(app(Impex::class)->body($dropped))->toBeNull()
        ->and($dropped->bytes)->toBe(7)
        ->and($dropped->body_sha256)->toBe(hash('sha256', '{"n":1}'));
});

it('records a send that never got an answer', function (): void {
    Http::fake(['vendor.test/*' => Http::failedConnection('Connection timed out')]);

    $receipt = app(Impex::class)->send('vendor-hook', ['n' => 1]);

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    expect($message->sent_at)->toBeNull()
        ->and($message->status_code)->toBeNull()
        ->and($message->error['message'] ?? '')->toContain('Connection timed out');
});

it('refuses to send through an inbound or a disabled channel', function (): void {
    expect(fn () => app(Impex::class)->send('supplier-feed', ['n' => 1]))
        ->toThrow(ChannelUnavailableException::class, 'inbound');

    ChannelModel::factory()->create(['name' => 'paused', 'status' => 'disabled']);

    expect(fn () => app(Impex::class)->send('paused', ['n' => 1]))
        ->toThrow(ChannelUnavailableException::class, 'disabled');
});

it('guards an endpoint an outside party supplied against private addresses', function (): void {
    Http::fake();

    $channel = ChannelModel::factory()->create([
        'name' => 'subscriber-hook',
        'options' => ['url' => 'https://10.0.0.5/hook'],
        'owner_type' => 'subscriber',
        'owner_id' => '1',
    ]);

    $receipt = app(Impex::class)->send($channel->name, ['n' => 1]);

    expect(MessageModel::query()->findOrFail($receipt->messageId)->error['message'] ?? '')->toContain('private or reserved');

    Http::assertNothingSent();
});

it('writes to a disk through a file channel', function (): void {
    Storage::fake('drops');

    $receipt = app(Impex::class)->send('drop', new OutboundMessage(body: '{"a":1}', id: 'feed-1'));

    Storage::disk('drops')->assertExists('out/feed-1.json');

    expect(MessageModel::query()->findOrFail($receipt->messageId)->endpoint)->toBe('drops://out/feed-1.json');
});

it('builds a mail channel\'s mail from its JSON payload through the handler, recording the payload', function (): void {
    $receipt = app(Impex::class)->send('ops-mail', ['order' => 'SO-1']);

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    expect($message->sent_at)->not->toBeNull()
        ->and($message->transport)->toBe('mail')
        ->and($message->endpoint)->toBe('mailto:ops@example.test')
        ->and(app(Impex::class)->body($message))->toBe('{"order":"SO-1"}')
        ->and($message->headers)->toBe(['content-type' => 'application/json', 'to' => 'ops@example.test', 'subject' => 'Order shipped'])
        ->and(MessageModel::query()->count())->toBe(1);

    $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect($sent->getHtmlBody())->toContain('SO-1 is on its way');
});

it('mails the JSON itself, or a subscription\'s digest, when a mail channel names no handler', function (): void {
    config()->set('impex.channels.ops-mail.options', ['mailer' => 'array', 'to' => 'ops@example.test', 'subject' => 'Stock']);

    app(Impex::class)->send('ops-mail', ['sku' => 'ABC-1']);
    app(Impex::class)->send('ops-mail', ['type' => 'events', 'stream' => 'fixture.orders', 'events' => [['subject' => 'SO-1', 'type' => 'order.placed']]]);

    $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();

    expect($messages[0]->getOriginalMessage()->getSubject())->toBe('Stock')
        ->and($messages[0]->getOriginalMessage()->getHtmlBody())->toContain('&quot;sku&quot;: &quot;ABC-1&quot;')
        ->and($messages[1]->getOriginalMessage()->getSubject())->toBe('1 change(s) in fixture.orders');
});

it('refuses a mail handler that is not a MailHandler, recording the failure', function (): void {
    config()->set('impex.channels.ops-mail.options.handler', Impex::class);

    $receipt = app(Impex::class)->send('ops-mail', ['order' => 'SO-1']);

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    // A mistake in the channel, which trying again does not mend.
    expect($message->failed())->toBeTrue()
        ->and($message->error['message'] ?? null)->toContain('not a')
        ->and($message->startedRun->steps()->sole()->attempts)->toBe(1);
});

it('refuses a payload that is not JSON on every transport, before anything leaves', function (string $channel): void {
    Http::fake();
    Storage::fake('drops');

    expect(fn () => app(Impex::class)->send($channel, "sku,qty\nA,1"))->toThrow(NonJsonPayloadException::class, 'JSON only')
        ->and(fn () => app(Impex::class)->send($channel, new OutboundMessage(body: null)))->toThrow(NonJsonPayloadException::class);

    Http::assertNothingSent();
    expect(MessageModel::query()->count())->toBe(0)
        ->and(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);
})->with(['vendor-hook', 'drop', 'ops-mail']);

it('sends a payload without a content type as application/json', function (): void {
    Http::fake(['vendor.test/*' => Http::response(['ok' => true])]);

    app(Impex::class)->send('vendor-hook', new OutboundMessage(body: '{"sku":"ABC-1"}'));
    app(Impex::class)->send('vendor-hook', new OutboundMessage(body: '{"sku":"ABC-2"}', headers: ['content-type' => 'application/vnd.vendor+json']));

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Content-Type', 'application/json') && $request['sku'] === 'ABC-1');
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Content-Type', 'application/vnd.vendor+json'));
});

it('writes ledger rows without firing a model event for each', function (): void {
    Http::fake(['vendor.test/*' => Http::response()]);
    Event::fake([MessageCreatingEvent::class]);

    app(Impex::class)->send('vendor-hook', ['n' => 1]);

    Event::assertNotDispatched(MessageCreatingEvent::class);
    expect(MessageModel::query()->count())->toBe(1);
});

it('describes a channel without its secrets', function (): void {
    $described = ChannelConfig::fromArray('x', [
        'direction' => 'outbound',
        'credentials' => ['signing_secret' => 'never-shown'],
    ])->describe();

    expect(json_encode($described))->not->toContain('never-shown')
        ->and($described['verifies_signatures'])->toBeTrue();
});
