<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Run\Enums;

enum StepType: string
{
    case Action = 'action';
    case Rollback = 'rollback';
    case SideEffect = 'side_effect';
    case Signal = 'signal';
    case FanOut = 'fan_out';
    case Batch = 'batch';
    case Child = 'child';
    case Timer = 'timer';

    /**
     * Whether a drive executes the step by invoking its action.
     *
     * Every other type is recorded by the replay itself (side effects,
     * fan-out markers) or resolved from outside it: a signal by its delivery,
     * a timer by the sweep, a child by its run, a batch by its items. Running
     * one as an action would resolve its name as a class and fail it.
     */
    public function isExecutable(): bool
    {
        return match ($this) {
            self::Action, self::Rollback => true,
            default => false,
        };
    }
}
