<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Support;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use HashContext;
use Psr\Http\Message\StreamInterface;
use RefactorCircus\Impex\Domains\Channel\Exceptions\NonJsonPayloadException;
use RefactorCircus\Impex\Domains\Message\Data\StreamedBody;
use RuntimeException;

/**
 * A streamed outbound body, checked as JSON (or NDJSON) as the transport
 * reads it.
 *
 * Every chunk read goes through JsonStreamValidator, into a running sha256
 * and size, and into a spool (a temp stream that moves to disk past a few
 * megabytes) the ledger keeps the body from. The first invalid byte throws,
 * which stops the transport mid-send; failure() keeps the reason and offset
 * for the receipt, since a filesystem or HTTP client may swallow the throw.
 */
final class ValidatingStream implements StreamInterface
{
    use StreamDecoratorTrait;

    private readonly JsonStreamValidator $validator;

    private readonly HashContext $hash;

    /** @var resource */
    private mixed $spool;

    private int $bytes = 0;

    private bool $ended = false;

    private ?NonJsonPayloadException $failure = null;

    public function __construct(
        private readonly StreamInterface $stream,
        public readonly bool $ndjson = false,
    ) {
        $this->validator = new JsonStreamValidator(lines: $ndjson);
        $this->hash = hash_init('sha256');

        $spool = fopen('php://temp/maxmemory:'.(4 * 1024 * 1024), 'w+b');

        if ($spool === false) {
            throw new RuntimeException('Impex could not open a temp stream to spool the body.');
        }

        $this->spool = $spool;
    }

    public function read(int $length): string
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $data = $this->stream->read($length);

        try {
            $this->validator->write($data);

            if ($data !== '') {
                hash_update($this->hash, $data);
                fwrite($this->spool, $data);
                $this->bytes += strlen($data);
            }

            if (! $this->ended && $this->stream->eof()) {
                $this->ended = true;
                $this->validator->finish();
            }
        } catch (NonJsonPayloadException $e) {
            $this->failure = $e;

            throw $e;
        }

        return $data;
    }

    /**
     * Reads whatever the transport left unread, so the whole body is
     * checked, hashed and spooled even when the other side stopped reading.
     */
    public function drain(): void
    {
        try {
            while ($this->failure === null && ! $this->ended) {
                $this->read(65536);
            }
        } catch (NonJsonPayloadException) {
            // Kept in failure().
        }
    }

    public function failure(): ?NonJsonPayloadException
    {
        return $this->failure;
    }

    public function bytes(): int
    {
        return $this->bytes;
    }

    public function sha256(): ?string
    {
        return $this->bytes === 0 ? null : hash_final(hash_copy($this->hash));
    }

    /**
     * What was read, for the ledger: size, sha256 and the spool, rewound.
     */
    public function recorded(): StreamedBody
    {
        rewind($this->spool);

        return new StreamedBody($this->spool, $this->bytes, $this->sha256());
    }

    public function getSize(): ?int
    {
        // Unknown until read: an HTTP body is sent chunked.
        return null;
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('A streamed body cannot be rewound.');
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function eof(): bool
    {
        return $this->failure !== null || $this->ended || $this->stream->eof();
    }

    public function getContents(): string
    {
        $contents = '';

        while (! $this->eof()) {
            $contents .= $this->read(65536);
        }

        return $contents;
    }

    public function __toString(): string
    {
        try {
            return $this->getContents();
        } catch (NonJsonPayloadException) {
            return '';
        }
    }
}
