<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Support;

use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;

/**
 * Checks JSON as it streams past, chunk by chunk, without holding it: one
 * JSON document (an array of a million rows, say), or NDJSON, one JSON value
 * per line.
 *
 * A document is checked by a small syntax state machine: the containers that
 * are open, what may come next, and the token being read when a chunk ends
 * inside one. NDJSON keeps only the line being read and checks each one with
 * json_validate(). Either way the bytes must be UTF-8. The first thing wrong
 * throws NonJsonPayloadException with its byte offset; finish() says whether
 * the stream ended on a complete document.
 */
final class JsonStreamValidator
{
    private const int VALUE = 0;

    private const int VALUE_OR_CLOSE = 1;

    private const int KEY = 2;

    private const int KEY_OR_CLOSE = 3;

    private const int COLON = 4;

    private const int COMMA_OR_CLOSE = 5;

    private const int DONE = 6;

    /** Bytes read so far. */
    private int $offset = 0;

    /** @var list<string> The open containers, `{` or `[`. */
    private array $stack = [];

    private int $expect = self::VALUE;

    /** The token being read across a chunk boundary: string, escape, unicode, number, literal. */
    private ?string $token = null;

    /** The string being read is an object key. */
    private bool $key = false;

    /** Hex digits still due in a \u escape, or the rest of a literal. */
    private int $unicode = 0;

    private string $literal = '';

    /** Where in a number: sign, zero, int, dot, frac, e, esign, exp. */
    private string $number = '';

    /** A UTF-8 sequence cut by the chunk boundary. */
    private string $carry = '';

    /** NDJSON: the line being read, and where it started. */
    private string $line = '';

    private int $lineStart = 0;

    private bool $sawValue = false;

    private bool $finished = false;

    public function __construct(private readonly bool $lines = false) {}

    /**
     * Whether a whole text is NDJSON: at least one line, each a JSON value.
     */
    public static function isNdjson(string $text): bool
    {
        $validator = new self(lines: true);

        try {
            $validator->write($text);
            $validator->finish();
        } catch (NonJsonPayloadException) {
            return false;
        }

        return true;
    }

    /**
     * What a content type carries: `json` for application/json or
     * application/*+json, `ndjson` for application/x-ndjson, null for
     * anything else. Parameters such as charset are ignored.
     */
    public static function kind(?string $contentType): ?string
    {
        $type = strtolower(trim(explode(';', $contentType ?? '')[0]));

        return match (true) {
            $type === 'application/x-ndjson' => 'ndjson',
            $type === 'application/json', preg_match('#^application/[a-z0-9.+-]+\+json$#', $type) === 1 => 'json',
            default => null,
        };
    }

    /**
     * Whether a whole text is what its kind says: one JSON document, or
     * NDJSON.
     */
    public static function accepts(string $text, string $kind): bool
    {
        return $kind === 'ndjson' ? self::isNdjson($text) : json_validate($text);
    }

    public function offset(): int
    {
        return $this->offset;
    }

    /**
     * @throws NonJsonPayloadException
     */
    public function write(string $chunk): void
    {
        if ($chunk === '') {
            return;
        }

        $this->utf8($chunk);

        if ($this->lines) {
            $this->writeLines($chunk);
        } else {
            $this->writeDocument($chunk);
        }

        $this->offset += strlen($chunk);
    }

    /**
     * The stream ended: it must have ended on a complete document, or on
     * complete lines with at least one value.
     *
     * @throws NonJsonPayloadException
     */
    public function finish(): void
    {
        if ($this->finished) {
            return;
        }

        $this->finished = true;

        if ($this->carry !== '') {
            throw NonJsonPayloadException::invalidAt($this->offset - strlen($this->carry), 'it is not UTF-8');
        }

        if ($this->lines) {
            $this->checkLine($this->line, $this->lineStart);

            if (! $this->sawValue) {
                throw NonJsonPayloadException::invalidAt($this->offset, 'it holds no JSON value');
            }

            return;
        }

        if ($this->token === 'number') {
            $this->endNumber($this->offset);
        }

        if ($this->token !== null || $this->expect !== self::DONE) {
            throw NonJsonPayloadException::invalidAt($this->offset, 'it ends before the JSON is complete');
        }
    }

    /**
     * UTF-8 across chunks: a sequence cut by the boundary waits for the next.
     */
    private function utf8(string $chunk): void
    {
        $bytes = $this->carry.$chunk;
        $cut = 0;

        // Up to three trailing bytes may be the start of a cut sequence.
        for ($i = 1; $i <= min(3, strlen($bytes)); $i++) {
            $byte = ord($bytes[strlen($bytes) - $i]);

            if (($byte & 0xC0) === 0x80) {
                continue;
            }

            $length = match (true) {
                $byte >= 0xF0 => 4,
                $byte >= 0xE0 => 3,
                $byte >= 0xC0 => 2,
                default => 1,
            };

            $cut = $length > $i ? $i : 0;

            break;
        }

        $whole = substr($bytes, 0, strlen($bytes) - $cut);

        if (! mb_check_encoding($whole, 'UTF-8')) {
            throw NonJsonPayloadException::invalidAt($this->offset - strlen($this->carry), 'it is not UTF-8');
        }

        $this->carry = substr($bytes, strlen($bytes) - $cut);
    }

    private function writeLines(string $chunk): void
    {
        $at = 0;
        $length = strlen($chunk);

        while ($at < $length) {
            $newline = strpos($chunk, "\n", $at);

            if ($newline === false) {
                $this->line .= substr($chunk, $at);

                return;
            }

            $this->checkLine($this->line.substr($chunk, $at, $newline - $at), $this->lineStart);
            $this->line = '';
            $this->lineStart = $this->offset + $newline + 1;
            $at = $newline + 1;
        }
    }

    private function checkLine(string $line, int $start): void
    {
        $line = rtrim($line, "\r");

        if (trim($line) === '') {
            return;
        }

        if (! json_validate($line)) {
            throw NonJsonPayloadException::invalidAt($start, 'a line is not a JSON value');
        }

        $this->sawValue = true;
    }

    private function writeDocument(string $chunk): void
    {
        $length = strlen($chunk);
        $i = 0;

        while ($i < $length) {
            if ($this->token !== null) {
                $i = $this->continueToken($chunk, $i, $length);

                continue;
            }

            $i += strspn($chunk, " \t\r\n", $i);

            if ($i >= $length) {
                break;
            }

            $char = $chunk[$i];
            $at = $this->offset + $i;

            switch ($this->expect) {
                case self::VALUE_OR_CLOSE:
                    if ($char === ']') {
                        $this->close('[', $at);
                        $i++;

                        break;
                    }

                    $i = $this->startValue($chunk, $i, $at);

                    break;

                case self::VALUE:
                    $i = $this->startValue($chunk, $i, $at);

                    break;

                case self::KEY_OR_CLOSE:
                    if ($char === '}') {
                        $this->close('{', $at);
                        $i++;

                        break;
                    }

                    // no break: a key is the other choice
                case self::KEY:
                    if ($char !== '"') {
                        throw NonJsonPayloadException::invalidAt($at, 'an object key must be a string');
                    }

                    $this->token = 'string';
                    $this->key = true;
                    $i++;

                    break;

                case self::COLON:
                    if ($char !== ':') {
                        throw NonJsonPayloadException::invalidAt($at, 'a key must be followed by a colon');
                    }

                    $this->expect = self::VALUE;
                    $i++;

                    break;

                case self::COMMA_OR_CLOSE:
                    $open = $this->stack[array_key_last($this->stack)] ?? null;

                    if ($char === ',') {
                        $this->expect = $open === '{' ? self::KEY : self::VALUE;
                    } elseif (($char === '}' && $open === '{') || ($char === ']' && $open === '[')) {
                        $this->close($open, $at);
                    } else {
                        throw NonJsonPayloadException::invalidAt($at, 'a value must be followed by a comma or a closing bracket');
                    }

                    $i++;

                    break;

                default:
                    throw NonJsonPayloadException::invalidAt($at, 'there is more after the JSON document');
            }
        }
    }

    private function startValue(string $chunk, int $i, int $at): int
    {
        $char = $chunk[$i];

        if ($char === '{' || $char === '[') {
            $this->stack[] = $char;
            $this->expect = $char === '{' ? self::KEY_OR_CLOSE : self::VALUE_OR_CLOSE;

            return $i + 1;
        }

        if ($char === '"') {
            $this->token = 'string';
            $this->key = false;

            return $i + 1;
        }

        if ($char === '-' || ctype_digit($char)) {
            $this->token = 'number';
            $this->number = $char === '-' ? 'sign' : ($char === '0' ? 'zero' : 'int');

            return $i + 1;
        }

        foreach (['t' => 'rue', 'f' => 'alse', 'n' => 'ull'] as $first => $rest) {
            if ($char === $first) {
                $this->token = 'literal';
                $this->literal = $rest;

                return $i + 1;
            }
        }

        throw NonJsonPayloadException::invalidAt($at, 'a value is expected');
    }

    private function continueToken(string $chunk, int $i, int $length): int
    {
        $at = $this->offset + $i;

        switch ($this->token) {
            case 'string':
                $i += strcspn($chunk, "\"\\\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0A\x0B\x0C\x0D\x0E\x0F\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F", $i);

                if ($i >= $length) {
                    return $i;
                }

                $char = $chunk[$i];

                if ($char === '"') {
                    $this->token = null;
                    $this->endValue($this->key);
                } elseif ($char === '\\') {
                    $this->token = 'escape';
                } else {
                    throw NonJsonPayloadException::invalidAt($this->offset + $i, 'a string holds a control character');
                }

                return $i + 1;

            case 'escape':
                $char = $chunk[$i];

                if ($char === 'u') {
                    $this->token = 'unicode';
                    $this->unicode = 4;
                } elseif (str_contains('"\\/bfnrt', $char)) {
                    $this->token = 'string';
                } else {
                    throw NonJsonPayloadException::invalidAt($at, 'a string holds an unknown escape');
                }

                return $i + 1;

            case 'unicode':
                if (! ctype_xdigit($chunk[$i])) {
                    throw NonJsonPayloadException::invalidAt($at, 'a \u escape needs four hex digits');
                }

                if (--$this->unicode === 0) {
                    $this->token = 'string';
                }

                return $i + 1;

            case 'literal':
                if ($chunk[$i] !== $this->literal[0]) {
                    throw NonJsonPayloadException::invalidAt($at, 'a value is expected');
                }

                $this->literal = substr($this->literal, 1);

                if ($this->literal === '') {
                    $this->token = null;
                    $this->endValue(false);
                }

                return $i + 1;

            default:
                return $this->continueNumber($chunk[$i], $i, $at);
        }
    }

    private function continueNumber(string $char, int $i, int $at): int
    {
        $digit = ctype_digit($char);

        $next = match ($this->number) {
            'sign' => $digit ? ($char === '0' ? 'zero' : 'int') : null,
            'zero' => match ($char) {
                '.' => 'dot',
                'e', 'E' => 'e',
                default => null,
            },
            'int' => $digit ? 'int' : match ($char) {
                '.' => 'dot',
                'e', 'E' => 'e',
                default => null,
            },
            'dot' => $digit ? 'frac' : null,
            'frac' => $digit ? 'frac' : (in_array($char, ['e', 'E'], true) ? 'e' : null),
            'e' => $digit ? 'exp' : (in_array($char, ['+', '-'], true) ? 'esign' : null),
            'esign' => $digit ? 'exp' : null,
            default => $digit ? 'exp' : null,
        };

        if ($next !== null) {
            $this->number = $next;

            return $i + 1;
        }

        // The number ended before this character, which is read again.
        $this->endNumber($at);

        return $i;
    }

    private function endNumber(int $at): void
    {
        if (! in_array($this->number, ['zero', 'int', 'frac', 'exp'], true)) {
            throw NonJsonPayloadException::invalidAt($at, 'a number is incomplete');
        }

        $this->token = null;
        $this->endValue(false);
    }

    private function endValue(bool $key): void
    {
        if ($key) {
            $this->expect = self::COLON;

            return;
        }

        $this->expect = $this->stack === [] ? self::DONE : self::COMMA_OR_CLOSE;
    }

    private function close(string $open, int $at): void
    {
        if (array_pop($this->stack) !== $open) {
            throw NonJsonPayloadException::invalidAt($at, 'a bracket closes the wrong container');
        }

        $this->endValue(false);
    }
}
