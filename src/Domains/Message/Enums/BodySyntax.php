<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Enums;

use DOMDocument;

/**
 * What a message body is written in, so an edited body can be checked before
 * it is replayed: by its content type when the ledger kept that header, by
 * its first character otherwise.
 */
enum BodySyntax: string
{
    case Json = 'json';
    case Xml = 'xml';
    case Text = 'text';

    /**
     * The syntax of a body, from its content type or, without one, by
     * sniffing: a body that opens with `{` or `[` is JSON, with `<` XML.
     */
    public static function detect(?string $contentType, string $body): self
    {
        $type = strtolower($contentType ?? '');

        if (str_contains($type, 'json')) {
            return self::Json;
        }

        if (str_contains($type, 'xml')) {
            return self::Xml;
        }

        if ($type !== '') {
            return self::Text;
        }

        return match (substr(ltrim($body), 0, 1)) {
            '{', '[' => self::Json,
            '<' => self::Xml,
            default => self::Text,
        };
    }

    /**
     * Whether a body parses as this syntax. Plain text always does. XML is
     * parsed without the network and without substituting entities, so a
     * body cannot make the server fetch or expand anything.
     */
    public function accepts(string $body): bool
    {
        return match ($this) {
            self::Json => json_validate($body),
            self::Xml => self::parsesAsXml($body),
            self::Text => true,
        };
    }

    private static function parsesAsXml(string $body): bool
    {
        if (trim($body) === '') {
            return false;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            return (new DOMDocument)->loadXML($body, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
