<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RefactorCircus\Impex\Domains\Flow\Actions\ListFlowsAction;
use RefactorCircus\Impex\Domains\Flow\Actions\RunFlowAction;
use RefactorCircus\Impex\Domains\Flow\Data\RunFlowData;
use RefactorCircus\Impex\Domains\Flow\Events\FlowRanActionEvent;
use RefactorCircus\Impex\Domains\Flow\Events\FlowRunningActionEvent;
use RefactorCircus\Impex\Domains\Flow\Exceptions\UnknownFlowException;
use RefactorCircus\Impex\Domains\Run\Actions\ShowRunAction;
use RefactorCircus\Impex\Domains\Run\Events\RunCreatingEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunShownActionEvent;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Subscription\Actions\CreateSubscriberAction;
use RefactorCircus\Impex\Domains\Subscription\Data\CreateSubscriberData;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberCreatedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberCreatedEvent;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use RefactorCircus\Impex\Tests\Fixtures\Calls;
use RefactorCircus\Impex\Tests\Fixtures\LinearFlow;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

beforeEach(function (): void {
    Calls::reset();
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['linear' => LinearFlow::class]);
});

/**
 * Record every event of a kind, in order.
 *
 * @param  class-string  $kind
 * @return ArrayObject<int, object>
 */
function recordImpexEvents(string $kind): ArrayObject
{
    /** @var ArrayObject<int, object> $seen */
    $seen = new ArrayObject;

    Event::listen($kind, function (object $event) use ($seen): void {
        $seen->append($event);
    });

    return $seen;
}

it('maps every Eloquent hook of every model to its own event', function (): void {
    $hooks = ['retrieved', 'creating', 'created', 'updating', 'updated', 'saving', 'saved', 'deleting', 'deleted', 'replicating'];

    $models = array_map(
        fn (string $path): string => 'RefactorCircus\\Impex\\Domains\\'.basename(dirname($path, 2)).'\\Models\\'.basename($path, '.php'),
        glob(dirname(__DIR__, 2).'/src/Domains/*/Models/*.php') ?: [],
    );

    foreach ($models as $class) {
        $map = (fn (): array => $this->dispatchesEvents)->call(new $class);

        expect(array_keys($map))->toEqualCanonicalizing($hooks)
            ->and(array_map(fn (string $event): bool => is_subclass_of($event, ModelLifecycleEvent::class), array_values($map)))
            ->not->toContain(false);
    }

    expect($models)->toHaveCount(14);
});

it('fires model events as a run executes', function (): void {
    $seen = recordImpexEvents(ModelLifecycleEvent::class);

    $run = app(RunFlowAction::class)->execute('linear', new RunFlowData(arguments: [1]));
    RunModel::query()->find($run->getKey());

    $fired = collect($seen)
        ->map(fn (ModelLifecycleEvent $event): string => class_basename($event->model()).'.'.$event->hook())
        ->unique();

    // Steps are claimed and completed with atomic query-builder updates, which
    // Eloquent does not turn into model events; their creation still is one.
    expect($fired)->toContain('RunModel.creating', 'RunModel.created', 'RunModel.updated', 'RunModel.retrieved', 'RunStepModel.creating', 'RunStepModel.created', 'RunStepModel.retrieved');
});

it('lets a creating listener stop a run being recorded', function (): void {
    Event::listen(RunCreatingEvent::class, fn (): bool => false);

    expect(RunModel::query()->create(['flow' => 'linear', 'flow_class' => LinearFlow::class])->exists)->toBeFalse()
        ->and(RunModel::query()->count())->toBe(0);
});

it('gives every action exactly one start, one finish and one failed event', function (): void {
    $actions = glob(dirname(__DIR__, 2).'/src/Domains/*/Actions/*Action.php') ?: [];
    $unpaired = [];

    foreach ($actions as $path) {
        $source = (string) file_get_contents($path);

        preg_match_all('/([A-Za-z]+ActionEvent)::dispatch/', $source, $matches);

        $kinds = array_map(
            // Each action's events live in its domain's Events namespace.
            fn (string $event): string => match (true) {
                is_subclass_of('RefactorCircus\\Impex\\Domains\\'.basename(dirname($path, 2)).'\\Events\\'.$event, ActionStartingEvent::class) => 'start',
                is_subclass_of('RefactorCircus\\Impex\\Domains\\'.basename(dirname($path, 2)).'\\Events\\'.$event, ActionFailedEvent::class) => 'failed',
                default => 'finish',
            },
            $matches[1],
        );

        sort($kinds);

        if ($kinds !== ['failed', 'finish', 'start']) {
            $unpaired[] = basename($path, '.php');
        }
    }

    expect($actions)->toHaveCount(40)
        ->and($unpaired)->toBe([]);
});

it('starts and finishes each action, carrying its input and result', function (): void {
    $starts = recordImpexEvents(ActionStartingEvent::class);
    $finishes = recordImpexEvents(ActionFinishedEvent::class);

    $run = app(RunFlowAction::class)->execute('linear', new RunFlowData(arguments: [1]));
    app(ShowRunAction::class)->execute($run);
    app(ListFlowsAction::class)->execute();

    expect(array_map(fn (object $event): string => class_basename($event), $starts->getArrayCopy()))
        ->toBe(['FlowRunningActionEvent', 'RunShowingActionEvent', 'FlowsListingActionEvent'])
        ->and(array_map(fn (object $event): string => class_basename($event), $finishes->getArrayCopy()))
        ->toBe(['FlowRanActionEvent', 'RunShownActionEvent', 'FlowsListedActionEvent']);

    expect($starts[0])->toBeInstanceOf(FlowRunningActionEvent::class)
        ->and($starts[0]->slug)->toBe('linear')
        ->and($finishes[0])->toBeInstanceOf(FlowRanActionEvent::class)
        ->and($finishes[0]->run->is($run))->toBeTrue()
        ->and($finishes[1])->toBeInstanceOf(RunShownActionEvent::class);
});

it('starts a refused action but never finishes it', function (): void {
    $starts = recordImpexEvents(FlowRunningActionEvent::class);
    $finishes = recordImpexEvents(FlowRanActionEvent::class);

    expect(fn (): RunModel => app(RunFlowAction::class)->execute('missing'))->toThrow(UnknownFlowException::class);

    expect($starts)->toHaveCount(1)
        ->and($finishes)->toHaveCount(0);
});

it('finishes an action only once the transaction around it commits', function (): void {
    $finishes = recordImpexEvents(FlowRanActionEvent::class);

    DB::transaction(function () use ($finishes): void {
        app(RunFlowAction::class)->execute('linear', new RunFlowData(arguments: [1]));

        expect($finishes)->toHaveCount(0);
    });

    expect($finishes)->toHaveCount(1);
});

it('fires no finished event when the write it wraps rolls back', function (): void {
    $finishes = recordImpexEvents(SubscriberCreatedActionEvent::class);

    // Inside the action's own transaction.
    Event::listen(SubscriberCreatedEvent::class, function (): never {
        throw new RuntimeException('rolled back');
    });

    expect(fn (): SubscriberModel => app(CreateSubscriberAction::class)->execute(new CreateSubscriberData(name: 'Vendor')))
        ->toThrow(RuntimeException::class, 'rolled back');

    Event::forget(SubscriberCreatedEvent::class);

    // Around the action, after it returned.
    try {
        DB::transaction(function (): void {
            app(CreateSubscriberAction::class)->execute(new CreateSubscriberData(name: 'Vendor'));

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
        //
    }

    expect($finishes)->toHaveCount(0)
        ->and(SubscriberModel::query()->count())->toBe(0);
});
