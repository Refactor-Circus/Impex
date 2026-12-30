<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Data;

/**
 * What one sweep did.
 */
final readonly class SweepReport
{
    public function __construct(
        public int $timers = 0,
        public int $leases = 0,
        public int $batches = 0,
        public int $expiredSteps = 0,
        public int $expiredRuns = 0,
        public int $detections = 0,
        public int $deliveries = 0,
        public int $started = 0,
    ) {}

    /**
     * Whether the sweep found anything to do.
     */
    public function idle(): bool
    {
        return $this->total() === 0;
    }

    public function total(): int
    {
        return $this->timers + $this->leases + $this->batches + $this->expiredSteps + $this->expiredRuns
            + $this->detections + $this->deliveries + $this->started;
    }

    public function summary(): string
    {
        return sprintf(
            '%d timer(s) fired, %d lease(s) reclaimed, %d batch(es) finalised, '.
            '%d step(s) and %d run(s) past their deadline, '.
            '%d stream(s) queued for detection, %d subscription(s) queued for delivery, '.
            '%d waiting run(s) started.',
            $this->timers,
            $this->leases,
            $this->batches,
            $this->expiredSteps,
            $this->expiredRuns,
            $this->detections,
            $this->deliveries,
            $this->started,
        );
    }
}
