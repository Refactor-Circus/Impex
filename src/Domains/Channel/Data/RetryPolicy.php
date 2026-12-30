<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Data;

/**
 * How often a message is tried, and how long to wait in between.
 */
final readonly class RetryPolicy
{
    private const int TRIES = 5;

    /** One minute, 5 minutes, 15 minutes, an hour. */
    private const array BACKOFF = [60, 300, 900, 3600];

    /**
     * @param  int  $tries  Attempts in all, the first included.
     * @param  non-empty-list<int>  $backoff  Seconds to wait after each failed
     *                                        attempt, the last repeating.
     */
    public function __construct(
        public int $tries = self::TRIES,
        public array $backoff = self::BACKOFF,
    ) {}

    /**
     * The channel's own settings over the package's (`impex.outbound.retry`),
     * each on its own. A value that makes no sense counts as unset.
     *
     * @param  array<string, mixed>|null  $channel
     * @param  array<string, mixed>|null  $defaults
     */
    public static function from(?array $channel, ?array $defaults): self
    {
        return new self(
            tries: self::tries($channel) ?? self::tries($defaults) ?? self::TRIES,
            backoff: self::backoff($channel) ?? self::backoff($defaults) ?? self::BACKOFF,
        );
    }

    /**
     * @param  array<string, mixed>|null  $settings
     */
    private static function tries(?array $settings): ?int
    {
        $tries = $settings['tries'] ?? null;

        return is_numeric($tries) && (int) $tries >= 1 ? (int) $tries : null;
    }

    /**
     * @param  array<string, mixed>|null  $settings
     * @return non-empty-list<int>|null
     */
    private static function backoff(?array $settings): ?array
    {
        $waits = $settings['backoff'] ?? null;
        $waits = array_values(array_filter(is_array($waits) ? $waits : [$waits], is_numeric(...)));

        return $waits === [] ? null : array_map(fn (int|float|string $wait): int => max(0, (int) $wait), $waits);
    }
}
