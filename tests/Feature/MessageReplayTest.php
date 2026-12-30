<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Impex\Domains\Artifact\Models\ArtifactModel;
use RefactorCircus\Impex\Domains\Artifact\Services\PayloadStore;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Message\Actions\ReplayMessageAction;
use RefactorCircus\Impex\Domains\Message\Data\ReplayMessageData;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Events\MessageReplayedActionEvent;
use RefactorCircus\Impex\Domains\Message\Events\MessageReplayingActionEvent;
use RefactorCircus\Impex\Domains\Message\Mcp\Tools\ReplayMessageTool;
use RefactorCircus\Impex\Domains\Message\Mcp\Tools\ShowMessageBodyTool;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Impex\Tests\Fixtures\Calls;
use RefactorCircus\Impex\Tests\Fixtures\PayloadFlow;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\User;

beforeEach(function (): void {
    Calls::reset();
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['ingest' => PayloadFlow::class]);
    config()->set('impex.channels', [
        'supplier-feed' => [
            'direction' => 'inbound',
            'signing_secret' => 'shhh',
            'flow' => 'ingest',
            'store_headers' => ['content-type', 'x-request-id'],
            'idempotency_header' => 'X-Request-Id',
        ],
        'vendor-hook' => [
            'direction' => 'outbound',
            'transport' => 'http',
            'options' => ['url' => 'https://vendor.test/hooks', 'headers' => ['X-Source' => 'impex']],
            'credentials' => ['signing_secret' => 'whsec_'.base64_encode('topsecret')],
            'store_headers' => ['content-type', 'webhook-id'],
            'retry' => ['tries' => 1],
        ],
        'quiet-hook' => [
            'direction' => 'outbound',
            'transport' => 'http',
            'options' => ['url' => 'https://vendor.test/quiet'],
            'body_policy' => 'none',
            'retry' => ['tries' => 1],
        ],
        'drop' => [
            'direction' => 'outbound',
            'transport' => 'file',
            'options' => ['disk' => 'drops', 'path' => 'out/{id}.json'],
        ],
        'ops-mail' => [
            'direction' => 'outbound',
            'transport' => 'mail',
            'options' => ['mailer' => 'array', 'to' => 'ops@example.test', 'subject' => 'Stock'],
        ],
    ]);
});

/**
 * Receive a signed webhook on the inbound channel, as an upstream sends it.
 *
 * @param  array<string, mixed>  $headers
 */
function receiveWebhook(string $body, string $requestId = 'req-1'): MessageModel
{
    test()->call('POST', '/impex/channels/supplier-feed', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'shhh'),
        'HTTP_X_REQUEST_ID' => $requestId,
    ], content: $body)->assertStatus(202);

    return MessageModel::query()->where('idempotency_key', $requestId)->firstOrFail();
}

/**
 * Send through the outbound webhook channel against a failing upstream.
 */
function failedSend(string $channel = 'vendor-hook', string $body = '{"sku":"ABC-1"}'): MessageModel
{
    Http::fake(['vendor.test/*' => Http::sequence()->push('down', 500)->push(['ok' => true], 202)]);

    $receipt = app(Impex::class)->send($channel, new OutboundMessage(body: $body, headers: ['Content-Type' => 'application/json']));

    return MessageModel::query()->findOrFail($receipt->messageId);
}

/**
 * Fail the run an inbound message started, as a flow failing does.
 */
function failRunOf(MessageModel $message): void
{
    RunModel::query()->whereKey($message->started_run_id)->update(['status' => RunStatus::Failed]);
}

/**
 * The original's columns that matter, to prove a replay leaves it alone.
 *
 * @return array<string, mixed>
 */
function ledgerRow(MessageModel $message): array
{
    return MessageModel::query()->findOrFail($message->id)->makeVisible('body')->getAttributes();
}

// ---------------------------------------------------------------- inbound

it('replays an inbound message unchanged through its channel\'s flow, as a new run and a linked message', function (): void {
    $user = signInToApi();
    $original = receiveWebhook('{"sku":"ABC-1"}');
    failRunOf($original);
    $before = ledgerRow($original);

    $response = $this->postJson(route('impex.messages.replay', $original))
        ->assertCreated()
        ->assertJsonPath('data.replayed_from_id', $original->id)
        ->assertJsonPath('data.body_edited', false)
        ->assertJsonPath('data.direction', 'inbound')
        ->assertJsonPath('data.channel', 'supplier-feed');

    $replay = MessageModel::query()->findOrFail($response->json('data.id'));
    $run = RunModel::query()->findOrFail($replay->started_run_id);

    expect($replay->id)->not->toBe($original->id)
        ->and($run->id)->not->toBe($original->started_run_id)
        ->and($run->trigger)->toBe(RunTrigger::Channel)
        ->and($run->status)->toBe(RunStatus::Completed)
        ->and(app(Impex::class)->result($run))->toBe(['received' => ['sku' => 'ABC-1']])
        ->and(Calls::count('ingest'))->toBe(2)
        // A replay is not a redelivery: it carries no idempotency key, so
        // it is never folded into the original.
        ->and($replay->idempotency_key)->toBeNull()
        ->and($replay->headers)->toBe($original->headers)
        // Authorization is off in these tests, so nobody is recorded.
        ->and($replay->replayed_by_id)->toBeNull()
        ->and(ledgerRow($original))->toBe($before);

    unset($user);
});

it('replays an inbound message with an edited body, which the new run receives', function (): void {
    signInToApi();
    $original = receiveWebhook('{"sku":"ABC-1"}');
    failRunOf($original);
    $before = ledgerRow($original);

    $response = $this->postJson(route('impex.messages.replay', $original), ['body' => "{\n  \"sku\": \"ABC-2\"\n}"])
        ->assertCreated()
        ->assertJsonPath('data.body_edited', true);

    $replay = MessageModel::query()->findOrFail($response->json('data.id'));

    expect(app(Impex::class)->body($replay))->toBe("{\n  \"sku\": \"ABC-2\"\n}")
        ->and(app(Impex::class)->result($replay->startedRun))->toBe(['received' => ['sku' => 'ABC-2']])
        ->and(ledgerRow($original))->toBe($before)
        ->and(app(Impex::class)->body($original->refresh()))->toBe('{"sku":"ABC-1"}');
});

it('lists a message\'s replays by replayed_from', function (): void {
    signInToApi();
    $original = receiveWebhook('{"sku":"ABC-1"}');
    failRunOf($original);

    $replay = app(ReplayMessageAction::class)->execute($original);

    $this->getJson(route('impex.messages.index', ['replayed_from' => $original->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $replay->id);
});

// --------------------------------------------------------------- outbound

it('replays an outbound message through its channel\'s transport, signed and to the same endpoint', function (): void {
    signInToApi();
    $original = failedSend();
    $before = ledgerRow($original);

    $response = $this->postJson(route('impex.messages.replay', $original), ['body' => '{"sku":"ABC-9"}'])
        ->assertCreated()
        ->assertJsonPath('data.direction', 'outbound')
        ->assertJsonPath('data.replayed_from_id', $original->id)
        ->assertJsonPath('data.body_edited', true);

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://vendor.test/hooks'
        && $request->body() === '{"sku":"ABC-9"}'
        && $request->hasHeader('X-Source', 'impex')
        && $request->hasHeader('webhook-signature')
        && $request->hasHeader('Content-Type', 'application/json'));

    $replay = MessageModel::query()->findOrFail($response->json('data.id'));

    expect(app(Impex::class)->body($replay))->toBe('{"sku":"ABC-9"}')
        ->and($replay->status_code)->toBe(202)
        ->and($replay->started_run_id)->not->toBe($original->started_run_id)
        ->and($replay->endpoint)->toBe($original->endpoint)
        ->and(ledgerRow($original))->toBe($before);
});

it('replays an outbound file drop to the same path on its disk', function (): void {
    Storage::fake('drops');
    signInToApi();

    $original = app(Impex::class)->record(channel: 'drop', endpoint: 'drops://out/one.json', body: '{"order":1}', transport: 'file');
    MessageModel::query()->whereKey($original->id)->update(['error' => json_encode(['message' => 'The disk refused the write.'])]);

    $this->postJson(route('impex.messages.replay', $original), ['body' => '{"order":2}'])->assertCreated();

    Storage::disk('drops')->assertExists('out/one.json');
    expect(Storage::disk('drops')->get('out/one.json'))->toBe('{"order":2}');
});

it('replays a mail with an edited payload, built again by the channel\'s handler', function (): void {
    signInToApi();

    $receipt = app(Impex::class)->send('ops-mail', ['sku' => 'ABC-1']);
    MessageModel::query()->whereKey($receipt->messageId)->update(['error' => json_encode(['message' => 'SMTP said no.'])]);

    $response = $this->postJson(route('impex.messages.replay', $receipt->messageId), ['body' => '{"sku":"ABC-2"}'])->assertCreated();

    $replay = MessageModel::query()->findOrFail($response->json('data.id'));
    $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect(app(Impex::class)->body($replay))->toBe('{"sku":"ABC-2"}')
        ->and($replay->endpoint)->toBe('mailto:ops@example.test')
        ->and($replay->body_edited)->toBeTrue()
        ->and($sent->getHtmlBody())->toContain('ABC-2')
        ->and($sent->getTo()[0]->getAddress())->toBe('ops@example.test');
});

it('answers the new message over MCP, sharing the action', function (): void {
    $original = failedSend();

    mcpTool(ReplayMessageTool::class, ['message' => $original->id])
        ->assertOk()
        ->assertSee($original->id)
        ->assertSee('"body_edited":false');

    expect(MessageModel::query()->where('replayed_from_id', $original->id)->count())->toBe(1);
});

// ---------------------------------------------------------------- refusals

it('refuses a message whose body was not kept', function (): void {
    signInToApi();
    $original = failedSend('quiet-hook');

    expect($original->body)->toBeNull();

    $this->postJson(route('impex.messages.replay', $original))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message' => 'was not kept']);

    expect(MessageModel::query()->count())->toBe(1);
});

it('refuses a message whose body artifact is gone', function (): void {
    signInToApi();
    config()->set('impex.artifacts.inline_threshold', 4);
    $original = failedSend();

    expect($original->body_artifact_id)->not->toBeNull();

    // Its object deleted from under the row, as an artifact past its
    // retention is.
    $artifact = ArtifactModel::query()->findOrFail($original->body_artifact_id);
    Storage::disk($artifact->disk)->delete($artifact->path);
    app(PayloadStore::class)->forget();

    $this->postJson(route('impex.messages.replay', $original))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message' => 'is gone']);
});

it('refuses an edit that is not valid JSON', function (): void {
    signInToApi();
    $original = failedSend();

    $this->postJson(route('impex.messages.replay', $original), ['body' => '{"sku": '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body' => 'not valid JSON']);

    Http::assertSentCount(1);
});

it('refuses to replay a body from before channels were JSON-only, edited or not', function (): void {
    Storage::fake('drops');
    signInToApi();
    $original = app(Impex::class)->record(channel: 'drop', endpoint: 'drops://out/one.xml', body: '<order id="1"/>', transport: 'file');
    MessageModel::query()->whereKey($original->id)->update(['status_code' => 500]);

    $this->postJson(route('impex.messages.replay', $original), ['body' => '{"order":2}'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body' => 'Channels carry JSON only']);

    $this->postJson(route('impex.messages.replay', $original))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message' => 'Channels carry JSON only']);

    $this->getJson(route('impex.messages.body.show', $original))
        ->assertOk()
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.editable', false)
        ->assertJsonPath('data.reason', 'not_json')
        ->assertJsonPath('data.body', null);

    expect(MessageModel::query()->count())->toBe(1);
});

it('refuses an edit over the editable size limit', function (): void {
    signInToApi();
    config()->set('impex.messages.replay.editable_max_bytes', 10);
    $original = failedSend();

    $this->postJson(route('impex.messages.replay', $original), ['body' => '{"sku":"ABCDEFGHIJ"}'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body' => 'over the 10-byte limit']);
});

it('refuses every replay while replay is switched off', function (): void {
    signInToApi();
    config()->set('impex.messages.replay.enabled', false);
    $original = failedSend();

    $this->postJson(route('impex.messages.replay', $original))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message' => 'switched off']);
});

it('refuses an inbound message whose channel starts no flow', function (): void {
    signInToApi();
    $original = receiveWebhook('{"sku":"ABC-1"}');
    failRunOf($original);
    config()->set('impex.channels.supplier-feed.flow', null);

    $this->postJson(route('impex.messages.replay', $original))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message' => 'starts no flow']);
});

// -------------------------------------------------------------- the body

it('serves the full body for an editor, and says why when it cannot', function (): void {
    signInToApi();
    $original = failedSend();

    $this->getJson(route('impex.messages.body.show', $original))
        ->assertOk()
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.editable', true)
        ->assertJsonPath('data.reason', null)
        ->assertJsonPath('data.body', '{"sku":"ABC-1"}')
        ->assertJsonPath('data.content_type', 'application/json')
        ->assertJsonPath('data.editable_max_bytes', 1048576);

    config()->set('impex.messages.replay.editable_max_bytes', 4);

    $this->getJson(route('impex.messages.body.show', $original))
        ->assertOk()
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.editable', false)
        ->assertJsonPath('data.reason', 'too_large')
        ->assertJsonPath('data.body', null);

    $quiet = failedSend('quiet-hook');

    mcpTool(ShowMessageBodyTool::class, ['message' => $quiet->id])
        ->assertOk()
        ->assertSee('"available":false')
        ->assertSee('"reason":"not_kept"');
});

it('loads a body kept on the artifact disk', function (): void {
    signInToApi();
    config()->set('impex.artifacts.inline_threshold', 4);
    $original = failedSend();

    expect($original->body_artifact_id)->not->toBeNull();

    $this->getJson(route('impex.messages.body.show', $original))
        ->assertOk()
        ->assertJsonPath('data.body', '{"sku":"ABC-1"}');

    $this->postJson(route('impex.messages.replay', $original), ['body' => '{"sku":"ABC-3"}'])->assertCreated();
});

// ---------------------------------------------------------------- events

it('announces the replay, with an audit entry about the original that keeps the body out', function (): void {
    Event::fake([MessageReplayingActionEvent::class, MessageReplayedActionEvent::class]);
    $original = failedSend();
    $user = User::forceCreate(['name' => 'Operator', 'email' => 'operator@example.test', 'password' => 'x']);

    $replay = app(ReplayMessageAction::class)->execute($original, new ReplayMessageData(body: "{\"sku\":\"ABC-1\",\n\"token\":\"s3cr3t\"}"), $user);

    expect($replay->replayed_by_type)->toBe($user->getMorphClass())
        ->and($replay->replayed_by_id)->toBe((string) $user->getKey());

    Event::assertDispatched(MessageReplayingActionEvent::class, fn (MessageReplayingActionEvent $event): bool => $event->message->is($original));
    Event::assertDispatched(MessageReplayedActionEvent::class, function (MessageReplayedActionEvent $event) use ($original, $replay): bool {
        $context = $event->auditContext();

        return $event instanceof Auditable
            && $event->auditSubject()->is($original)
            && $context['original_id'] === $original->id
            && $context['replay_id'] === $replay->id
            && $context['body_edited'] === true
            && $context['diff']['lines_added'] === 2
            && $context['diff']['lines_removed'] === 1
            && ! str_contains((string) json_encode($context), 's3cr3t');
    });
});

// --------------------------------------------------------- authorization

describe('with authorization on', function (): void {
    beforeEach(function (): void {
        config()->set('impex.authorization.enabled', true);
        $this->permissions = FakePermissions::install();
        $this->operator = User::forceCreate(['name' => 'Operator', 'email' => 'op@example.test', 'password' => 'x']);
    });

    it('answers a guest 401', function (): void {
        $original = failedSend();

        $this->postJson(route('impex.messages.replay', $original))->assertUnauthorized();
        $this->getJson(route('impex.messages.body.show', $original))->assertUnauthorized();
    });

    it('replays a failed message with impex.messages.replay, recording who did', function (): void {
        $original = failedSend();

        $this->actingAs($this->operator)->postJson(route('impex.messages.replay', $original))->assertForbidden();

        $this->permissions->grant($this->operator, 'impex.messages.replay');

        $this->actingAs($this->operator)->postJson(route('impex.messages.replay', $original))
            ->assertCreated()
            ->assertJsonPath('data.replayed_by_type', $this->operator->getMorphClass())
            ->assertJsonPath('data.replayed_by_id', (string) $this->operator->getKey());
    });

    it('refuses a message that did not fail without impex.messages.replay-any', function (): void {
        Http::fake(['vendor.test/*' => Http::response(['ok' => true], 202)]);
        $receipt = app(Impex::class)->send('vendor-hook', new OutboundMessage(body: '{"sku":"ABC-1"}', headers: ['Content-Type' => 'application/json']));
        $original = MessageModel::query()->findOrFail($receipt->messageId);

        $this->permissions->grant($this->operator, 'impex.messages.replay');

        $this->actingAs($this->operator)->postJson(route('impex.messages.replay', $original))->assertForbidden();

        $this->permissions->grant($this->operator, 'impex.messages.replay-any');

        $this->actingAs($this->operator)->postJson(route('impex.messages.replay', $original))->assertCreated();
    });

    it('treats an inbound message whose run failed as failed', function (): void {
        $original = receiveWebhook('{"sku":"ABC-1"}');
        $this->permissions->grant($this->operator, 'impex.messages.replay');

        $this->actingAs($this->operator)->postJson(route('impex.messages.replay', $original))->assertForbidden();

        failRunOf($original);

        $this->actingAs($this->operator)->postJson(route('impex.messages.replay', $original))->assertCreated();
    });

    it('serves the body to whoever may view the message', function (): void {
        $original = failedSend();

        $this->actingAs($this->operator)->getJson(route('impex.messages.body.show', $original))->assertForbidden();

        $this->permissions->grant($this->operator, 'impex.messages.view');

        $this->actingAs($this->operator)->getJson(route('impex.messages.body.show', $original))->assertOk();
    });

    it('refuses over MCP without the ability', function (): void {
        $original = failedSend();
        $this->actingAs($this->operator);

        mcpTool(ReplayMessageTool::class, ['message' => $original->id])->assertHasErrors(['Unauthorized.']);
    });
});

it('lets any signed-in caller replay any message while authorization is off', function (): void {
    Http::fake(['vendor.test/*' => Http::response(['ok' => true], 202)]);
    $receipt = app(Impex::class)->send('vendor-hook', new OutboundMessage(body: '{"sku":"ABC-1"}', headers: ['Content-Type' => 'application/json']));

    signInToApi();

    $this->postJson(route('impex.messages.replay', $receipt->messageId))->assertCreated();
});

it('keeps an inbound message direction on its replay', function (): void {
    signInToApi();
    $original = receiveWebhook('{"sku":"ABC-1"}');
    failRunOf($original);

    $replay = app(ReplayMessageAction::class)->execute($original);

    expect($replay->direction)->toBe(Direction::Inbound)
        ->and($replay->signature_valid)->toBeNull();
});
