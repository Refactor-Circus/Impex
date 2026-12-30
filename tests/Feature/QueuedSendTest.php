<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RefactorCircus\Impex\Domains\Artifact\Models\ArtifactModel;
use RefactorCircus\Impex\Domains\Channel\Contracts\ChannelHandler;
use RefactorCircus\Impex\Domains\Channel\Contracts\MessageBuilder;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelLoopException;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use RefactorCircus\Impex\Domains\Flow\Support\Flow;
use RefactorCircus\Impex\Domains\Message\Actions\ReplayMessageAction;
use RefactorCircus\Impex\Domains\Message\Exceptions\MessageRefusedException;
use RefactorCircus\Impex\Domains\Message\Flows\DeliverMessage;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Services\Engine;
use RefactorCircus\Impex\Domains\Signal\Enums\TimerKind;
use RefactorCircus\Impex\Domains\Signal\Models\TimerModel;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Impex\Jobs\DriveRun;
use RefactorCircus\Impex\Jobs\ExecuteStep;
use RefactorCircus\Impex\Support\Tables;
use RefactorCircus\Impex\Tests\Fixtures\Calls;

/*
 * Impex::send() records the message, queues a run and returns. These cover
 * what happens between that and the message getting across.
 */

final class ShipOrderFlow extends Flow
{
    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    public function handle(array $order): array
    {
        $sent = $this->deliver()->run();

        return ['order' => $order['order'] ?? null, 'message' => $this->messageId(), 'status' => $sent['status_code'] ?? null];
    }
}

final class LatestOrder implements MessageBuilder
{
    /** @var array<int, array<string, mixed>> */
    public static array $orders = [];

    public function build(ChannelConfig $channel, OutboundMessage $reference): ?OutboundMessage
    {
        $order = self::$orders[json_decode((string) $reference->body, true)['order']] ?? null;

        return $order === null ? null : OutboundMessage::json($order, ['X-Built' => 'yes'], endpoint: 'https://vendor.test/orders');
    }
}

final class SendOn
{
    public function __construct(private readonly Impex $impex) {}

    /**
     * @return array<string, string>
     */
    public function execute(string $channel): array
    {
        return ['message' => $this->impex->send($channel, ['on' => true])->messageId];
    }
}

final class SendOnFlow extends Flow
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): mixed
    {
        return $this->action(SendOn::class, $payload['to'] ?? 'loop')->tries(3)->run();
    }
}

final class OwnClient
{
    public function __construct(private readonly Impex $impex) {}

    /**
     * @param  array<string, mixed>  $order
     */
    public function execute(string $messageId, array $order, bool $report): string
    {
        $response = Http::post('https://erp.test/orders', $order);

        if ($response->failed()) {
            if ($report) {
                $this->impex->report($messageId, TransportResult::failed('The ERP said no.', $response->status(), $response->body()));
            }

            throw new RuntimeException('The ERP said no.');
        }

        if ($report) {
            $this->impex->report($messageId, TransportResult::sent($response->status(), $response->body(), endpoint: 'https://erp.test/orders'), 12);
        }

        return 'SO-1';
    }
}

final class OwnClientFlow extends Flow
{
    /**
     * @param  array<string, mixed>  $order
     */
    public function handle(array $order): mixed
    {
        return $this->action(OwnClient::class, $this->messageId(), $order, $order['report'] ?? true)->tries(2)->run();
    }
}

final class LoudDelivery
{
    public static bool $sending = false;

    public function __construct(private readonly DeliverMessage $deliver) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(string $messageId): array
    {
        self::$sending = true;

        try {
            return $this->deliver->execute($messageId);
        } finally {
            self::$sending = false;
        }
    }
}

final class WrappedFlow extends Flow
{
    public function handle(): mixed
    {
        return $this->deliver(LoudDelivery::class)->run();
    }
}

final class ByKind implements ChannelHandler
{
    public function flow(ChannelConfig $channel, MessageModel $message, array $payload): ?string
    {
        return is_string($payload['flow'] ?? null) ? $payload['flow'] : null;
    }
}

beforeEach(function (): void {
    Calls::reset();
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['ship-order' => ShipOrderFlow::class, 'send-on' => SendOnFlow::class, 'own-client' => OwnClientFlow::class, 'wrapped' => WrappedFlow::class]);

    $http = ['direction' => 'outbound', 'transport' => 'http', 'options' => ['url' => 'https://vendor.test/hooks']];

    config()->set('impex.channels', [
        'hook' => [...$http, 'retry' => ['tries' => 3, 'backoff' => [10, 20]]],
        'slow-hook' => [...$http, 'retry' => ['tries' => 2, 'backoff' => 3600]],
        'private-hook' => [...$http, 'body_policy' => 'none', 'retry' => ['tries' => 2, 'backoff' => 0]],
        'orders' => [...$http, 'flow' => 'ship-order'],
        'picked' => [...$http, 'flow_handler' => ByKind::class],
        'erp' => [...$http, 'flow' => 'own-client'],
        'private-erp' => [...$http, 'flow' => 'own-client', 'body_policy' => 'none'],
        'wrapped-hook' => [...$http, 'flow' => 'wrapped', 'body_policy' => 'none', 'retry' => ['tries' => 2, 'backoff' => 1]],
        'loop' => [...$http, 'flow' => 'send-on'],
        'there' => [...$http, 'flow_handler' => ByKind::class, 'flow' => 'send-on'],
        'feed' => ['direction' => 'inbound', 'flow_handler' => ByKind::class],
    ]);
});

function messageOf(string $id): MessageModel
{
    return MessageModel::query()->findOrFail($id);
}

it('records the message and queues a run, sending nothing itself', function (): void {
    Queue::fake();
    Http::fake();

    $receipt = app(Impex::class)->send('hook', ['n' => 1]);
    $message = messageOf($receipt->messageId);

    Http::assertNothingSent();
    Queue::assertPushed(DriveRun::class, 1);

    expect($message->started_run_id)->toBe($receipt->runId)
        ->and($message->endpoint)->toBe('https://vendor.test/hooks')
        ->and($message->sent_at)->toBeNull()
        ->and($message->failed())->toBeFalse()
        ->and(RunModel::query()->findOrFail($receipt->runId)->flow)->toBe('impex:send');
});

it('sends nothing when the transaction it was called in rolls back', function (): void {
    Http::fake();

    DB::beginTransaction();
    app(Impex::class)->send('hook', ['n' => 1]);
    DB::rollBack();

    Http::assertNothingSent();
    expect(MessageModel::query()->count())->toBe(0)
        ->and(RunModel::query()->count())->toBe(0);
});

it('retries a failed send on one message, under one id, keeping each attempt\'s error on the step', function (): void {
    Http::fake(['vendor.test/*' => Http::sequence()->push('busy', 503)->push('gone', 404)->push(['ok' => true], 200)]);

    $receipt = app(Impex::class)->send('hook', new OutboundMessage(body: '{"n":1}', headers: ['X-Token' => 's3cr3t']));
    $message = messageOf($receipt->messageId);
    $step = RunModel::query()->findOrFail($receipt->runId)->steps()->sole();

    expect(MessageModel::query()->count())->toBe(1)
        ->and($message->status_code)->toBe(200)
        ->and($message->error)->toBeNull()
        ->and($message->failed())->toBeFalse()
        ->and($message->getRawOriginal('envelope'))->toBeNull()
        ->and($step->attempts)->toBe(3)
        ->and(array_column($step->error['attempts'], 'attempt'))->toBe([1, 2]);

    $ids = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('webhook-id')[0] ?? 'none')->unique();

    expect($ids)->toHaveCount(1);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Token', 's3cr3t'));
});

it('waits as long as the channel says between attempts', function (): void {
    Queue::fake();
    Http::fake(['vendor.test/*' => Http::response('busy', 503)]);

    $run = RunModel::query()->findOrFail(app(Impex::class)->send('hook', ['n' => 1])->runId);

    expect($run->steps()->count())->toBe(0);

    app(Engine::class)->drive($run->id);
    $step = $run->steps()->sole();

    foreach ([10, 20] as $delay) {
        app(Engine::class)->executeStep($run->id, $step->phase->value, $step->sequence);
        Queue::assertPushed(ExecuteStep::class, fn ($job): bool => $job->delay === $delay);
    }
});

it('waits on a timer when the wait is longer than the queue can delay', function (): void {
    Http::fake(['vendor.test/*' => Http::sequence()->push('busy', 503)->push(['ok' => true], 200)]);

    $receipt = app(Impex::class)->send('slow-hook', ['n' => 1]);

    expect(TimerModel::query()->sole()->kind)->toBe(TimerKind::StepRetry)
        ->and(messageOf($receipt->messageId)->failed())->toBeFalse()
        ->and(messageOf($receipt->messageId)->status_code)->toBe(503);

    $this->artisan('impex:tick');
    Http::assertSentCount(1);

    $this->travel(61)->minutes();
    $this->artisan('impex:tick');

    Http::assertSentCount(2);
    expect(messageOf($receipt->messageId)->sent_at)->not->toBeNull();
});

it('does not retry an answer that refuses the payload', function (int $status): void {
    Http::fake(['vendor.test/*' => Http::response('no', $status)]);

    $receipt = app(Impex::class)->send('hook', ['n' => 1]);

    Http::assertSentCount(1);
    expect(RunModel::query()->findOrFail($receipt->runId)->status)->toBe(RunStatus::Failed)
        ->and(messageOf($receipt->messageId)->failed())->toBeTrue();
})->with([400, 413, 415, 422]);

it('sends a message once per idempotency key', function (): void {
    Http::fake(['vendor.test/*' => Http::response()]);

    $first = app(Impex::class)->send('hook', new OutboundMessage(body: '{"n":1}', idempotencyKey: 'order-1'));
    $again = app(Impex::class)->send('hook', new OutboundMessage(body: '{"n":1}', idempotencyKey: 'order-1'));
    $other = app(Impex::class)->send('slow-hook', new OutboundMessage(body: '{"n":1}', idempotencyKey: 'order-1'));

    expect($again)->toEqual($first)
        ->and($other->messageId)->not->toBe($first->messageId)
        ->and($other->runId)->not->toBe($first->runId);
    Http::assertSentCount(2);
});

it('keeps the body until the message is sent, then applies the channel\'s policy', function (int $threshold): void {
    config()->set('impex.artifacts.inline_threshold', $threshold);
    Http::fake(['vendor.test/*' => Http::sequence()->push('busy', 503)->push('secret answer', 200)]);

    $receipt = app(Impex::class)->send('private-hook', ['n' => 'a private body']);
    $message = messageOf($receipt->messageId);

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->body() === '{"n":"a private body"}');

    expect($message->sent_at)->not->toBeNull()
        ->and($message->body)->toBeNull()
        ->and($message->body_artifact_id)->toBeNull()
        ->and($message->body_preview)->toBeNull()
        ->and($message->response_preview)->toBeNull()
        ->and($message->bytes)->toBe(22)
        ->and(ArtifactModel::query()->where('kind', 'body')->count())->toBe(0);
})->with([4, 262144]);

it('starts the channel\'s own flow, which delivers the message when it chooses', function (): void {
    Http::fake(['vendor.test/*' => Http::response([], 201)]);

    $receipt = app(Impex::class)->send('orders', ['order' => 'SO-1']);
    $run = RunModel::query()->findOrFail($receipt->runId);

    expect($run->flow)->toBe('ship-order')
        ->and(app(Impex::class)->result($run))->toBe(['order' => 'SO-1', 'message' => $receipt->messageId, 'status' => 201]);
    Http::assertSent(fn (Request $request): bool => $request->body() === '{"order":"SO-1"}');
});

it('sends through an action that wraps the send, with the channel\'s retries, and keeps no body in the run', function (): void {
    $during = [];
    Http::fake(['vendor.test/*' => function () use (&$during): mixed {
        $during[] = LoudDelivery::$sending;

        return Http::response([], count($during) === 1 ? 503 : 200);
    }]);

    $receipt = app(Impex::class)->send('wrapped-hook', ['who' => 'a private body']);

    expect($during)->toBe([true, true])
        ->and(LoudDelivery::$sending)->toBeFalse()
        ->and(messageOf($receipt->messageId)->sent_at)->not->toBeNull();

    foreach (['messages', 'runs', 'run_steps', 'artifacts'] as $table) {
        expect(json_encode(DB::table(Tables::name($table))->get()))->not->toContain('a private body');
    }
});

it('takes the outcome of a send the channel\'s flow made with its own client', function (): void {
    Http::fake(['erp.test/*' => Http::sequence()->push('busy', 503)->push('{"number":"SO-1"}', 201)]);

    $receipt = app(Impex::class)->send('erp', ['order' => 1]);
    $message = messageOf($receipt->messageId);

    expect($message->sent_at)->not->toBeNull()
        ->and($message->status_code)->toBe(201)
        ->and($message->response_preview)->toBe('{"number":"SO-1"}')
        ->and($message->endpoint)->toBe('https://erp.test/orders')
        ->and($message->duration_ms)->toBe(12)
        ->and($message->error)->toBeNull()
        ->and($message->failed())->toBeFalse()
        ->and($message->getRawOriginal('envelope'))->toBeNull();

    $this->travel(1)->hours();
    $this->artisan('impex:tick');
    Http::assertSentCount(2);
});

it('fails a message whose flow reported that its own client failed', function (): void {
    Http::fake(['erp.test/*' => Http::response('no stock', 409)]);

    $message = messageOf(app(Impex::class)->send('erp', ['order' => 1])->messageId);

    expect($message->failed())->toBeTrue()
        ->and($message->sent_at)->toBeNull()
        ->and($message->status_code)->toBe(409)
        ->and($message->error['message'])->toBe('The ERP said no.')
        ->and($message->response_preview)->toBe('no stock');
});

it('does not send again for a flow that reports nothing, and shows only a failure of its run', function (int $status, bool $failed): void {
    Http::fake(['erp.test/*' => Http::response([], $status)]);

    $receipt = app(Impex::class)->send('erp', ['order' => 1, 'report' => false]);
    $sent = Http::recorded()->count();

    $this->travel(1)->hours();
    $this->artisan('impex:tick');
    $message = messageOf($receipt->messageId);

    Http::assertSentCount($sent);
    expect($message->sent_at)->toBeNull()
        ->and($message->status_code)->toBeNull()
        ->and($message->failed())->toBe($failed)
        ->and($message->error['message'] ?? null)->toBe($failed ? 'Step [OwnClient] at sequence 0 failed: The ERP said no.' : null);
})->with([[200, false], [500, true]]);

it('keeps a message sent when a repeat reports a failure, and applies the body policy to a late report', function (): void {
    Http::fake(['erp.test/*' => Http::response('ok')]);
    $impex = app(Impex::class);
    $id = $impex->send('private-erp', ['order' => 1, 'report' => false])->messageId;

    $impex->report($id, TransportResult::sent(200, 'a private answer'));
    $impex->report($id, TransportResult::failed('late', 500));

    expect(messageOf($id)->sent_at)->not->toBeNull()
        ->and(messageOf($id)->status_code)->toBe(200)
        ->and(messageOf($id)->error)->toBeNull()
        ->and(messageOf($id)->response_preview)->toBeNull();

    $inbound = MessageModel::factory()->create(['direction' => 'inbound']);
    expect(fn () => $impex->report($inbound->id, TransportResult::sent()))->toThrow(MessageRefusedException::class, 'not an outbound')
        ->and(fn () => $impex->report('gone', TransportResult::sent()))->toThrow(MessageRefusedException::class, 'no longer in the ledger');
});

it('lets a handler pick the flow, in both directions', function (): void {
    Http::fake(['vendor.test/*' => Http::response()]);
    $flow = fn (string $run): string => RunModel::query()->findOrFail($run)->flow;

    expect($flow(app(Impex::class)->send('picked', ['flow' => 'ship-order'])->runId))->toBe('ship-order')
        ->and($flow(app(Impex::class)->send('picked', ['n' => 1])->runId))->toBe('impex:send');

    config()->set('impex.channels.feed.signing_secret', 'shhh');
    $receive = fn (string $body) => $this->call('POST', '/impex/channels/feed', server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'shhh'),
    ], content: $body)->assertStatus(202);

    $receive('{"flow":"send-on","to":"hook"}');
    $receive('{"n":1}');

    $inbound = MessageModel::query()->where('channel', 'feed')->orderBy('id')->get();

    expect($flow($inbound[0]->started_run_id))->toBe('send-on')
        ->and($inbound[1]->started_run_id)->toBeNull();
});

it('refuses a flow handler that is not a ChannelHandler, recording nothing', function (): void {
    config()->set('impex.channels.picked.flow_handler', Impex::class);

    expect(fn () => app(Impex::class)->send('picked', ['n' => 1]))->toThrow(ChannelUnavailableException::class, 'flow handler')
        ->and(MessageModel::query()->count())->toBe(0);
});

it('links a message to the run that caused it, apart from the one it started', function (): void {
    Http::fake(['vendor.test/*' => Http::response()]);

    $run = app(Impex::class)->run('send-on', [['to' => 'hook']]);
    $message = MessageModel::query()->sole();

    expect($message->run_id)->toBe($run->id)
        ->and($message->step_id)->toBe($run->steps()->sole()->id)
        ->and($message->started_run_id)->not->toBe($run->id);
});

it('stops a flow sending to the channel that started it, directly or through another', function (): void {
    Http::fake();

    $direct = app(Impex::class)->send('loop', ['to' => 'loop']);
    $run = RunModel::query()->findOrFail($direct->runId);

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->steps()->sole()->error['class'])->toBe(ChannelLoopException::class)
        ->and($run->steps()->sole()->attempts)->toBe(1)
        ->and(MessageModel::query()->count())->toBe(1);

    // loop -> there -> loop
    app(Impex::class)->send('loop', ['to' => 'there']);

    expect(MessageModel::query()->pluck('channel')->all())->toBe(['loop', 'loop', 'there']);
});

it('holds a message while its flow is paused, and sends it once resumed', function (): void {
    Http::fake(['vendor.test/*' => Http::response()]);
    $pause = FlowOverrideModel::query()->create(['slug' => 'impex:send', 'enabled' => false]);

    $receipt = app(Impex::class)->send('hook', ['n' => 1]);

    $this->travel(2)->days();
    $this->artisan('impex:tick');

    expect(RunModel::query()->findOrFail($receipt->runId)->status)->toBe(RunStatus::Pending);
    Http::assertNothingSent();

    $pause->update(['enabled' => true]);
    app()->forgetScopedInstances();
    $this->artisan('impex:tick');

    Http::assertSentCount(1);
    expect(messageOf($receipt->messageId)->sent_at)->not->toBeNull();
});

it('starts a run again whose first job was lost', function (): void {
    Http::fake(['vendor.test/*' => Http::response()]);
    $real = Queue::getFacadeRoot();
    Queue::fake();
    $receipt = app(Impex::class)->send('hook', ['n' => 1]);
    Queue::swap($real);

    $this->travel(6)->minutes();
    $this->artisan('impex:tick');

    expect(messageOf($receipt->messageId)->sent_at)->not->toBeNull();
});

it('does not send a message whose run was cancelled while it waited', function (): void {
    Http::fake(['vendor.test/*' => Http::response('busy', 503)]);

    $receipt = app(Impex::class)->send('slow-hook', ['n' => 1]);
    app(Impex::class)->cancel(RunModel::query()->findOrFail($receipt->runId));

    $this->travel(2)->hours();
    $this->artisan('impex:tick');

    Http::assertSentCount(1);
    // It failed when it was tried, so it can still be replayed.
    expect(messageOf($receipt->messageId)->failed())->toBeTrue();
});

it('sends a failed message again when its run is retried', function (): void {
    Http::fake(['vendor.test/*' => Http::sequence()->push('no', 422)->push(['ok' => true], 200)]);

    $receipt = app(Impex::class)->send('hook', new OutboundMessage(body: '{"n":1}', headers: ['X-Token' => 's3cr3t']));
    expect(messageOf($receipt->messageId)->failed())->toBeTrue();

    app(Impex::class)->retry(RunModel::query()->findOrFail($receipt->runId));

    $message = messageOf($receipt->messageId);

    expect($message->failed())->toBeFalse()
        ->and($message->status_code)->toBe(200)
        ->and(MessageModel::query()->count())->toBe(1);
    expect(Http::recorded()->last()[0]->hasHeader('X-Token', 's3cr3t'))->toBeTrue();
});

it('refuses to replay a message that is still being sent', function (): void {
    signInToApi();
    Http::fake(['vendor.test/*' => Http::response('busy', 503)]);

    $receipt = app(Impex::class)->send('slow-hook', ['n' => 1]);

    $this->postJson(route('impex.messages.replay', $receipt->messageId))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message' => 'still being sent']);
});

it('builds what it sends at each attempt from the reference it holds', function (): void {
    LatestOrder::$orders = [7 => ['customer' => 'Ada Marker']];
    Http::fake(['vendor.test/*' => function () {
        // Changed between the attempts.
        $answer = Http::response([], LatestOrder::$orders[7] === ['customer' => null] ? 200 : 503);
        LatestOrder::$orders[7] = ['customer' => null];

        return $answer;
    }]);

    $receipt = app(Impex::class)->send('hook', new OutboundMessage(body: '{"order":7}', builder: LatestOrder::class));
    $message = messageOf($receipt->messageId);

    expect(Http::recorded()->map(fn (array $pair): string => $pair[0]->body())->all())->toBe(['{"customer":"Ada Marker"}', '{"customer":null}'])
        ->and(Http::recorded()[0][0]->header('X-Built'))->toBe(['yes'])
        ->and($message->sent_at)->not->toBeNull()
        ->and($message->body)->toBe('{"order":7}')
        ->and($message->endpoint)->toBe('https://vendor.test/orders');

    foreach (['messages', 'runs', 'run_steps', 'artifacts'] as $table) {
        expect(DB::table(Tables::name($table))->get()->toJson())->not->toContain('Ada Marker');
    }
});

it('completes a message whose builder has nothing left to send, sending nothing', function (): void {
    LatestOrder::$orders = [];
    Http::fake();

    $message = messageOf(app(Impex::class)->send('hook', new OutboundMessage(body: '{"order":7}', builder: LatestOrder::class))->messageId);

    expect($message->failed())->toBeFalse()->and($message->sent_at)->not->toBeNull()->and($message->status_code)->toBeNull();
    Http::assertNothingSent();
});

it('builds a replayed message again', function (): void {
    LatestOrder::$orders = [7 => ['v' => 1]];
    Http::fake(['vendor.test/*' => Http::sequence()->push([], 400)->push([], 200)]);
    $failed = messageOf(app(Impex::class)->send('hook', new OutboundMessage(body: '{"order":7}', builder: LatestOrder::class))->messageId);

    LatestOrder::$orders = [7 => ['v' => 2]];
    $replay = app(ReplayMessageAction::class)->execute($failed);

    expect($replay->refresh()->sent_at)->not->toBeNull()
        ->and($replay->body)->toBe('{"order":7}')
        ->and(Http::recorded()[1][0]->body())->toBe('{"v":2}');
});

it('refuses for good a message whose builder is no builder', function (): void {
    Http::fake();
    $message = messageOf(app(Impex::class)->send('hook', new OutboundMessage(body: '{}', builder: stdClass::class))->messageId);

    expect($message->failed())->toBeTrue()
        ->and($message->error['message'])->toContain('not a MessageBuilder')
        ->and($message->startedRun?->steps()->sole()->attempts)->toBe(1);
    Http::assertNothingSent();
});

it('leaves the flow registry unresolved at boot, so packages can register as it resolves', function (): void {
    expect(app()->resolved(FlowRegistry::class))->toBeFalse();

    app()->afterResolving(FlowRegistry::class, fn (FlowRegistry $flows) => $flows->register('late', ShipOrderFlow::class));
    expect(app(FlowRegistry::class)->has('late'))->toBeTrue()
        ->and(app(FlowRegistry::class)->has('impex:send'))->toBeTrue();
});

it('says why a run of the built-in flow started by hand has nothing to send', function (): void {
    $run = app(Impex::class)->run('impex:send');

    expect($run->refresh()->status)->toBe(RunStatus::Failed)
        ->and($run->error['message'])->toContain('not started by a message');
});

it('checks a stored channel\'s handler and retries', function (): void {
    signInToApi();
    $create = fn (array $options) => $this->postJson(route('impex.channels.store'), [
        'name' => 'c'.uniqid(), 'direction' => 'outbound', 'transport' => 'http', 'options' => ['url' => 'https://vendor.test', ...$options],
    ]);

    $create(['flow_handler' => Impex::class])->assertJsonValidationErrors(['options.flow_handler']);
    $create(['retry' => ['tries' => 0]])->assertJsonValidationErrors(['options.retry.tries']);
    $create(['retry' => ['backoff' => ['soon']]])->assertJsonValidationErrors(['options.retry.backoff']);

    $create(['flow_handler' => ByKind::class, 'retry' => ['tries' => 2, 'backoff' => [5]]])
        ->assertCreated()
        ->assertJsonPath('data.flow_handler', ByKind::class)
        ->assertJsonPath('data.retry.tries', 2);
});

it('moves the run inbound messages started out of run_id, and back', function (): void {
    $migration = require __DIR__.'/../../database/migrations/2026_12_30_000001_add_impex_queued_send_columns.php';
    $run = RunModel::factory()->create();
    $inbound = MessageModel::factory()->create(['direction' => 'inbound', 'run_id' => null, 'started_run_id' => $run->id]);
    $pruned = MessageModel::factory()->create(['direction' => 'inbound', 'run_id' => null, 'started_run_id' => '01jq0000000000000000000000']);
    $outbound = MessageModel::factory()->create(['direction' => 'outbound', 'run_id' => $run->id]);

    $migration->down();

    // A run already pruned has nothing to point at: run_id is a foreign key.
    expect($inbound->refresh()->run_id)->toBe($run->id)
        ->and($pruned->refresh()->run_id)->toBeNull();

    $migration->up();

    expect($inbound->refresh()->run_id)->toBeNull()
        ->and($inbound->started_run_id)->toBe($run->id)
        ->and($outbound->refresh()->run_id)->toBe($run->id)
        ->and($outbound->started_run_id)->toBeNull();
});
