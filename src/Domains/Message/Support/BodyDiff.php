<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Message\Support;

/**
 * What an edit changed in a body, without the body.
 *
 * A replay's audit entry records this summary rather than a diff: a body may
 * carry credentials or personal data, and the channel's body policy, not the
 * audit log, decides whether it is kept.
 */
final class BodyDiff
{
    /**
     * Lines added and removed (as a multiset, so a moved line counts once
     * each way), with the size and sha256 of both bodies.
     *
     * @return array{lines_added: int, lines_removed: int, bytes_before: int, bytes_after: int, sha256_before: string, sha256_after: string}
     */
    public static function summary(string $before, string $after): array
    {
        $old = self::counts($before);
        $new = self::counts($after);
        $added = 0;
        $removed = 0;

        foreach ($new as $line => $count) {
            $added += max(0, $count - ($old[$line] ?? 0));
        }

        foreach ($old as $line => $count) {
            $removed += max(0, $count - ($new[$line] ?? 0));
        }

        return [
            'lines_added' => $added,
            'lines_removed' => $removed,
            'bytes_before' => strlen($before),
            'bytes_after' => strlen($after),
            'sha256_before' => hash('sha256', $before),
            'sha256_after' => hash('sha256', $after),
        ];
    }

    /**
     * @return array<string, int>
     */
    private static function counts(string $body): array
    {
        if ($body === '') {
            return [];
        }

        $counts = [];

        foreach (preg_split('/\r\n|\n|\r/', $body) ?: [] as $line) {
            // Prefixed: a numeric line would otherwise become an int key.
            $key = 'l'.$line;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }
}
