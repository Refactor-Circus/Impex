<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\StepStatus;
use RefactorCircus\Impex\Domains\Run\Enums\StepType;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Models\RunStepModel;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Impex\Testing\Flows;
use RefactorCircus\Impex\Tests\Fixtures\AddOne;
use RefactorCircus\Impex\Tests\Fixtures\Calls;
use RefactorCircus\Impex\Tests\Fixtures\SignalFlow;
use RefactorCircus\Impex\Tests\Fixtures\SleepingFlow;
use RefactorCircus\Impex\Tests\Fixtures\TimeoutSignalFlow;

/*
 * A run driven in-process (`Impex::runSync()`, `Flows::run()`) that parks on
 * a signal or a timer comes back parked, untouched, and resumes once when the
 * signal arrives or the timer fires. The parked step is not an action: the
 * sync driver must never execute it.
 */

beforeEach(function (): void {
    Calls::reset();
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', [
        'signal' => SignalFlow::class,
        'timeout' => TimeoutSignalFlow::class,
        'sleeping' => SleepingFlow::class,
    ]);
});

function parkedStep(RunModel $run, StepType $type): RunStepModel
{
    return $run->forwardSteps()->where('type', $type)->sole();
}

it('returns a run parked on a signal untouched, without spinning to its budget', function (string $queue): void {
    config()->set('queue.default', $queue);
    $started = Carbon::now();

    $run = Flows::run('signal', seconds: 30);

    Flows::assertAwaitingSignal($run, 'approval');

    $step = parkedStep($run, StepType::Signal);

    expect($step->status)->toBe(StepStatus::Pending)
        ->and($step->attempts)->toBe(0)
        ->and($step->error)->toBeNull()
        ->and(Carbon::now()->diffInSeconds($started))->toBeLessThan(5);
})->with(['sync', 'null']);

it('resumes a sync run once its signal arrives, running every step once', function (): void {
    $run = Flows::run('signal');

    app(Impex::class)->signal($run, 'approval', ['approved' => true]);

    Flows::assertCompleted($run);
    Flows::assertStepRan($run, AddOne::class, times: 1);

    expect(app(Impex::class)->result($run))->toBe(['approval' => ['approved' => true]])
        ->and(parkedStep($run, StepType::Signal)->attempts)->toBe(0);
});

it('times out a sync run\'s signal wait when its timer fires', function (): void {
    $run = Flows::assertWaiting(Flows::run('timeout'));

    Flows::travelTo(Carbon::now()->addDays(4));

    Flows::assertCompleted($run);

    expect(parkedStep($run, StepType::Signal)->status)->toBe(StepStatus::Skipped)
        ->and(app(Impex::class)->result($run))->toBe(['approved' => false, 'timed_out' => true]);
});

it('wakes a sleeping sync run when its timer fires, running the rest once', function (): void {
    $run = Flows::assertWaiting(Flows::run('sleeping'));

    expect(parkedStep($run, StepType::Timer)->status)->toBe(StepStatus::Pending)
        ->and(Calls::count('after-sleep'))->toBe(0);

    Flows::travelTo(Carbon::now()->addDays(4));

    Flows::assertCompleted($run);
    Flows::assertStepRan($run, AddOne::class, times: 1);

    expect(Calls::count('after-sleep'))->toBe(1)
        ->and(parkedStep($run, StepType::Timer)->status)->toBe(StepStatus::Completed);
});

it('never executes a parked signal or timer step when steps are redelivered', function (string $flow, StepType $type): void {
    $run = Flows::assertWaiting(app(Impex::class)->run($flow));

    Flows::redeliverSteps($run);

    $step = parkedStep($run, $type);

    expect($run->refresh()->status)->toBe(RunStatus::Waiting)
        ->and($step->status)->toBe(StepStatus::Pending)
        ->and($step->attempts)->toBe(0)
        ->and($step->error)->toBeNull();
})->with([
    'signal' => ['signal', StepType::Signal],
    'timer' => ['sleeping', StepType::Timer],
]);

it('executes only action and rollback steps', function (): void {
    $executable = array_values(array_filter(StepType::cases(), fn (StepType $type): bool => $type->isExecutable()));

    expect($executable)->toBe([StepType::Action, StepType::Rollback]);
});
