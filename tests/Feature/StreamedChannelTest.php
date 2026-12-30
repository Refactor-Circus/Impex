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
 * Streamed sends: a payload too large to hold, sent as JSON or NDJSON. It is
 * read to its end and stored when it is accepted, so an invalid byte refuses
 * it with its offset before anything is recorded or sent.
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

/**
 * Where a send was refused for not being JSON.
 */
function refusedOffset(string $channel, OutboundMessage $message): ?int
{
    try {
        app(Impex::class)->send($channel, $message);
    } catch (NonJsonPayloadException $e) {
        return $e->offset;
    }

    return null;
}

it('streams NDJSON to a file drop, recording its size and sha256 and keeping the body', function (): void {
    $text = ndjson(5000);

    $receipt = app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf($text), headers: ['Content-Type' => 'application/x-ndjson'], id: 'feed-1'));

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    expect(Storage::disk('drops')->get('out/feed-1.json'))->toBe($text)
        ->and(Storage::disk('drops')->allFiles())->toBe(['out/feed-1.json'])
        ->and($message->bytes)->toBe(strlen($text))
        ->and($message->body_sha256)->toBe(hash('sha256', $text))
        ->and($message->body_artifact_id)->not->toBeNull()
        ->and(app(Impex::class)->body($message))->toBe($text);
});

it('streams a JSON array to a file drop', function (): void {
    $text = json_encode(array_map(fn (int $n): array => ['sku' => "SKU-{$n}"], range(1, 3000)));

    $receipt = app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf($text), id: 'feed-2'));

    expect(Storage::disk('drops')->get('out/feed-2.json'))->toBe($text);
});

it('refuses a stream at its first invalid line, before anything is recorded or written', function (): void {
    $good = ndjson(3000);
    $text = $good."{\"sku\": oops}\n".ndjson(10);

    expect(refusedOffset('drop', new OutboundMessage(stream: streamOf($text), headers: ['Content-Type' => 'application/x-ndjson'])))->toBe(strlen($good))
        ->and(MessageModel::query()->count())->toBe(0)
        ->and(Storage::disk('drops')->allFiles())->toBe([]);
});

it('refuses a truncated JSON document, before anything is written', function (): void {
    $text = substr(json_encode(array_map(fn (int $n): array => ['sku' => "SKU-{$n}"], range(1, 3000))), 0, -10);

    expect(refusedOffset('drop', new OutboundMessage(stream: streamOf($text))))->toBe(strlen($text))
        ->and(Storage::disk('drops')->allFiles())->toBe([]);
});

it('streams over HTTP as JSON, chunked, and records what went', function (): void {
    Http::fake(['vendor.test/*' => Http::response(['ok' => true], 202)]);
    $text = ndjson(200);

    $receipt = app(Impex::class)->send('feed', new OutboundMessage(stream: streamOf($text), headers: ['Content-Type' => 'application/x-ndjson']));

    $message = MessageModel::query()->findOrFail($receipt->messageId);

    expect($message->bytes)->toBe(strlen($text))
        ->and($message->body_sha256)->toBe(hash('sha256', $text));

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Content-Type', 'application/x-ndjson'));
});

it('refuses an HTTP stream that stops being JSON, with its offset', function (): void {
    Http::fake(['vendor.test/*' => Http::response(['ok' => true], 202)]);

    expect(refusedOffset('feed', new OutboundMessage(stream: streamOf('[1,2,'.str_repeat('3,', 1000).'x]'))))->toBe(2005);

    Http::assertNothingSent();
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

it('stores a streamed body whole, whatever characters fall on a chunk boundary', function (): void {
    config()->set('impex.artifacts.inline_threshold', 1024);
    $line = json_encode(['name' => 'Schloß "42\\" 🔐 Ünïcode', 'raw' => '🔐ß'], JSON_UNESCAPED_UNICODE)."\n";

    // Three shifts, so escapes and surrogate pairs land across the reads.
    foreach (['1', '1234', '1234567'] as $shift) {
        $text = $shift."\n".str_repeat($line, 4000);

        app(Impex::class)->send('drop', new OutboundMessage(stream: streamOf($text), headers: ['Content-Type' => 'application/x-ndjson'], id: 'u'.$shift));

        expect(Storage::disk('drops')->get("out/u{$shift}.json") === $text)->toBeTrue();
    }
});
