<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Support;

use Closure;

/**
 * The run and step this process is working for right now.
 *
 * A message sent from inside a flow is linked to the run that caused it
 * without the flow having to say so, which is also what lets a send that
 * would loop be refused. A stack, because on the sync queue one run's step
 * can drive another run before it returns.
 */
final class CurrentRun
{
    /** @var list<array{run: string, step: string|null}> */
    private array $stack = [];

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function during(string $runId, ?string $stepId, Closure $work): mixed
    {
        $this->stack[] = ['run' => $runId, 'step' => $stepId];

        try {
            return $work();
        } finally {
            array_pop($this->stack);
        }
    }

    public function runId(): ?string
    {
        return $this->stack === [] ? null : $this->stack[count($this->stack) - 1]['run'];
    }

    public function stepId(): ?string
    {
        return $this->stack === [] ? null : $this->stack[count($this->stack) - 1]['step'];
    }
}
