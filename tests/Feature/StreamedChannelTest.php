<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Impex\Tests\Fixtures\Calls;
use RefactorCircus\Impex\Tests\Fixtures\PayloadFlow;

/*
 * Streamed sends: a payload too large to hold, sent as JSON or NDJSON and
 * checked as it is written. The first invalid byte stops the send, which is
 * recorded as failed with its offset, and a file drop never leaves a partial
 * file where the partner reads.
 */

beforeEach(function (): void {
    Storage::fake('drops');
    Calls::reset();
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['ingest' => PayloadFlow::class]);
    config()->set('impex.channels', [
        'drop' => [
            'direction' => 'outbound',
            'transport' => 'file',
            'options' => ['disk' => 'drops', 'path' => 'out/{id}.json'],
        ],
        'feed' => [
            'direction' => 'outbound',
            'transport' => 'http',
            'options' => ['url' => 'https://vendor.test/feed'],
        ],
        'supplier-feed' => ['direction' => 'inbound', 'signing_secret' => 'shhh', 'flow' => 'ingest'],
    ]);
});

/**
 * A stream over a text, as a large file would be opened.
 *
 * @return resource
 */
function streamOf(string $text)
{
    $handle = fopen('php://temp', 'w+b');
    fwrite($handle, $text);
    rewind($handle);

    return $handle;
}

function ndjson(int $rows): string
{
    return implode("\n", array_map(fn (int $n): string => json_encode(['sku' => "SKU-{$n}", 'qty' => $n]), range(1, $rows)))."\n";
}

it('streams NDJSON to a file drop, recording its size and sha256 and keeping the body', function (): void {
    $text = ndjson(5000);

    $receipt = app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf($text), headers: ['Content-Type' => 'application/x-ndjson'], id: 'feed-1'));

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    expect($receipt->successful)->toBeTrue()
        ->and(Storage::disk('drops')->get('out/feed-1.json'))->toBe($text)
        ->and(Storage::disk('drops')->allFiles())->toBe(['out/feed-1.json'])
        ->and($message->bytes)->toBe(strlen($text))
        ->and($message->body_sha256)->toBe(hash('sha256', $text))
        ->and($message->body_artifact_id)->not->toBeNull()
        ->and(app(Impex::class)->body($message))->toBe($text);
});

it('streams a JSON array to a file drop', function (): void {
    $text = json_encode(array_map(fn (int $n): array => ['sku' => "SKU-{$n}"], range(1, 3000)));

    $receipt = app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf($text), id: 'feed-2'));

    expect($receipt->successful)->toBeTrue()
        ->and(Storage::disk('drops')->get('out/feed-2.json'))->toBe($text);
});

it('fails a stream at its first invalid line, recording the offset and leaving no partial file', function (): void {
    $good = ndjson(3000);
    $text = $good."{\"sku\": oops}\n".ndjson(10);

    $receipt = app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf($text), headers: ['Content-Type' => 'application/x-ndjson'], id: 'feed-3'));

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    expect($receipt->successful)->toBeFalse()
        ->and($receipt->error['class'])->toBe(NonJsonPayloadException::class)
        ->and($receipt->error['offset'])->toBe(strlen($good))
        ->and($message->failed())->toBeTrue()
        ->and($message->error['offset'])->toBe(strlen($good))
        ->and(Storage::disk('drops')->allFiles())->toBe([]);
});

it('fails a truncated JSON document, leaving no partial file', function (): void {
    $text = substr(json_encode(array_map(fn (int $n): array => ['sku' => "SKU-{$n}"], range(1, 3000))), 0, -10);

    $receipt = app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf($text), id: 'feed-4'));

    expect($receipt->successful)->toBeFalse()
        ->and($receipt->error['message'])->toContain('ends before the JSON is complete')
        ->and($receipt->error['offset'])->toBe(strlen($text))
        ->and(Storage::disk('drops')->allFiles())->toBe([]);
});

it('streams over HTTP as JSON, chunked, and records what went', function (): void {
    Http::fake(['vendor.test/*' => Http::response(['ok' => true], 202)]);
    $text = ndjson(200);

    $receipt = app(Impex::class)->send('feed', new OutboundMessage(stream: streamOf($text), headers: ['Content-Type' => 'application/x-ndjson']));

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    expect($receipt->successful)->toBeTrue()
        ->and($message->bytes)->toBe(strlen($text))
        ->and($message->body_sha256)->toBe(hash('sha256', $text));

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Content-Type', 'application/x-ndjson'));
});

it('fails an HTTP stream that stops being JSON, with its offset', function (): void {
    Http::fake(['vendor.test/*' => Http::response(['ok' => true], 202)]);

    $receipt = app(Impex::class)->send('feed', new OutboundMessage(stream: streamOf('[1,2,'.str_repeat('3,', 1000).'x]')));

    expect($receipt->successful)->toBeFalse()
        ->and($receipt->error['offset'])->toBe(2005);
});

it('refuses a stream whose content type is not JSON or NDJSON', function (): void {
    expect(fn () => app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf("a,b\n1,2"), headers: ['Content-Type' => 'text/csv'])))
        ->toThrow(NonJsonPayloadException::class, 'application/x-ndjson');

    expect(MessageModel::query()->count())->toBe(0);
});

it('replays a streamed message kept as an artifact, unchanged', function (): void {
    signInToApi();
    config()->set('impex.artifacts.inline_threshold', 1024);
    $text = ndjson(500);

    $receipt = app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf($text), headers: ['Content-Type' => 'application/x-ndjson'], id: 'feed-5'));
    MessageModel::query()->whereKey($receipt->messageId)->update(['error' => json_encode(['message' => 'The partner said the file was late.'])]);
    Storage::disk('drops')->delete('out/feed-5.json');

    $this->getJson(route('impex.messages.body.show', $receipt->messageId))
        ->assertJsonPath('data.editable', false)
        ->assertJsonPath('data.reason', 'ndjson');

    $this->postJson(route('impex.messages.replay', $receipt->messageId), ['body' => '{"sku":"x"}'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body' => 'NDJSON body cannot be edited']);

    $this->postJson(route('impex.messages.replay', $receipt->messageId))->assertCreated();

    expect(Storage::disk('drops')->get('out/feed-5.json'))->toBe($text);
});

it('takes NDJSON inbound, and refuses a line that is not JSON', function (): void {
    $receive = function (string $body): TestResponse {
        return test()->call('POST', '/impex/channels/supplier-feed', server: [
            'CONTENT_TYPE' => 'application/x-ndjson',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'shhh'),
        ], content: $body);
    };

    $receive("{\"sku\":\"A\"}\n{\"sku\":\"B\"}\n")->assertStatus(202);
    $receive("{\"sku\":\"A\"}\nsku,B\n")->assertStatus(422);

    expect(Calls::count('ingest'))->toBe(1);
});
