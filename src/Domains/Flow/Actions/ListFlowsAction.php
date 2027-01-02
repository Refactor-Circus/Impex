<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Flow\Actions;

use RefactorCircus\Impex\Domains\Flow\Events\FlowsListedActionEvent;
use RefactorCircus\Impex\Domains\Flow\Events\FlowsListingActionEvent;
use RefactorCircus\Impex\Domains\Flow\Events\FlowsListingFailedActionEvent;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use Throwable;

final class ListFlowsAction
{
    public function __construct(private readonly FlowRegistry $flows) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(): array
    {
        FlowsListingActionEvent::dispatch();

        try {
            $result = $this->perform();
        } catch (Throwable $exception) {
            FlowsListingFailedActionEvent::dispatch($exception);

            throw $exception;
        }

        FlowsListedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function perform(): array
    {
        $flows = [];

        foreach ($this->flows->all() as $slug => $class) {
            $flows[] = [
                'slug' => $slug,
                'class' => $class,
                'enabled' => $this->flows->enabled($slug),
                'schedule' => $this->flows->schedule($slug),
            ];
        }

        return $flows;
    }
}
