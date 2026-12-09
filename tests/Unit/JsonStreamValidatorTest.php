<?php

declare(strict_types=1);

use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Channel\Support\JsonStreamValidator;

/**
 * Feed a text through the validator in chunks of a size, as a stream would.
 */
function streamValid(string $text, int $chunk, bool $lines = false): bool
{
    $validator = new JsonStreamValidator(lines: $lines);

    try {
        foreach ($text === '' ? [] : str_split($text, $chunk) as $piece) {
            $validator->write($piece);
        }

        $validator->finish();
    } catch (NonJsonPayloadException) {
        return false;
    }

    return true;
}

it('agrees with json_validate on documents, whatever the chunk boundaries', function (string $text): void {
    foreach ([1, 2, 3, 7, 4096] as $chunk) {
        expect(streamValid($text, $chunk))->toBe(json_validate($text), "{$text} in chunks of {$chunk}");
    }
})->with([
    '{}', '[]', '[1,2,3]', '{"a":[1,{"b":null}],"c":"xéy\n"}', '-0.5e+10', '0', ' true ', '"\"', '{"é":1}', "[\"\xc3\xa9\"]",
    '', '01', '1.', '-', '"abc', '[1,]', '{"a" 1}', '{"a":1,}', 'tru', '[true false]', "\"\x01\"", '[1]x', '{"a":1}{"b":2}', '1e', '"\x"', '"\u12g4"', '[{]}', "\"\xff\"", "[\"\xc3\"]",
]);

it('agrees with json_validate on random text', function (): void {
    mt_srand(7);
    $alphabet = str_split('{}[]:,"\ 0123456789-+.eEtrufalsn');

    for ($n = 0; $n < 20000; $n++) {
        $text = '';

        for ($i = mt_rand(0, 10); $i > 0; $i--) {
            $text .= $alphabet[mt_rand(0, count($alphabet) - 1)];
        }

        expect(streamValid($text, mt_rand(1, 4)))->toBe(json_validate($text), $text);
    }
});

it('says where a stream stopped being JSON', function (): void {
    $validator = new JsonStreamValidator;
    $validator->write('[{"sku":"A"},');

    expect(fn () => $validator->write('{"sku":}]'))->toThrow(NonJsonPayloadException::class, 'at byte 20');
});

it('checks NDJSON line by line, naming the line that is not JSON', function (): void {
    expect(streamValid("{\"a\":1}\n{\"a\":2}\n", 3, lines: true))->toBeTrue()
        ->and(streamValid("{\"a\":1}\r\n\r\n[2]", 5, lines: true))->toBeTrue()
        ->and(streamValid('', 5, lines: true))->toBeFalse()
        ->and(streamValid("{\"a\":1}\n{\"a\":\n", 4, lines: true))->toBeFalse()
        ->and(JsonStreamValidator::isNdjson("{\"a\":1}\n{\"a\":2}"))->toBeTrue()
        ->and(JsonStreamValidator::isNdjson("{\n\"a\":1}"))->toBeFalse();

    $validator = new JsonStreamValidator(lines: true);
    $validator->write("{\"a\":1}\n");

    try {
        $validator->write("nope\n");
    } catch (NonJsonPayloadException $e) {
        expect($e->offset)->toBe(8);
    }
});

it('names what a content type carries', function (): void {
    expect(JsonStreamValidator::kind('application/json; charset=utf-8'))->toBe('json')
        ->and(JsonStreamValidator::kind('application/vnd.api+json'))->toBe('json')
        ->and(JsonStreamValidator::kind('application/x-ndjson'))->toBe('ndjson')
        ->and(JsonStreamValidator::kind('text/csv'))->toBeNull()
        ->and(JsonStreamValidator::kind(null))->toBeNull();
});
