<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use RefactorCircus\Impex\Domains\Flow\Support\Flow;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\StepStatus;
use RefactorCircus\Impex\Domains\Run\Exceptions\CannotRetryRunException;
use RefactorCircus\Impex\Domains\Run\Models\RunStepModel;
use RefactorCircus\Impex\Domains\Run\Services\Engine;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Impex\Jobs\ExecuteStep;
use RefactorCircus\Impex\Tests\Fixtures\AddOne;
use RefactorCircus\Impex\Tests\Fixtures\Calls;
use RefactorCircus\Impex\Tests\Fixtures\PagedSource;

/** Fails until the upstream is said to be back. */
final class FlakyUpstream
{
    /**
     * @return array<string, bool>
     */
    public function execute(): array
    {
        Calls::record('flaky');

        if ((Calls::$options['upstream'] ?? 'down') === 'down') {
            throw new RuntimeException('upstream down');
        }

        return ['ok' => true];
    }
}

final class FlakyFlow extends Flow
{
    /**
     * @return array<string, bool>
     */
    public function handle(): array
    {
        $this->action(AddOne::class, 1)->run();

        return $this->action(FlakyUpstream::class)->tries(2)->run();
    }
}

beforeEach(function (): void {
    Calls::reset();
    config()->set('impex.flows', ['flaky' => FlakyFlow::class]);
});

it('gives a step that used all its attempts a fresh set when its run is retried', function (): void {
    config()->set('queue.default', 'sync');

    $run = app(Impex::class)->run('flaky')->refresh();

    expect($run->status)->toBe(RunStatus::Failed)
        ->and(Calls::count('flaky'))->toBe(2);

    Calls::$options['upstream'] = 'up';

    $run = app(Impex::class)->retry($run)->refresh();

    expect($run->status)->toBe(RunStatus::Completed)
        ->and(Calls::count('flaky'))->toBe(3)
        ->and(Calls::count('add-one'))->toBe(1);
});

it('queues a step again when the worker running it died', function (): void {
    Queue::fake();

    $run = app(Impex::class)->run('flaky');
    app(Engine::class)->drive($run->id);

    RunStepModel::query()->where('run_id', $run->id)->update([
        'status' => StepStatus::Running->value,
        'attempts' => 1,
        'lease_token' => 'dead',
        'leased_until' => Carbon::now()->subMinute(),
    ]);

    $this->artisan('impex:tick')->assertSuccessful();

    Queue::assertPushed(ExecuteStep::class, 2);
});

/** Fails for one item until the upstream is back. */
final class FlakyItem
{
    /**
     * @param  array{key: string, n: int}  $item
     */
    public function execute(array $item): int
    {
        Calls::record('item');

        return $item['n'] === 2 && (Calls::$options['upstream'] ?? 'down') === 'down' ? throw new RuntimeException('upstream down') : $item['n'];
    }
}

final class FlakyBatchFlow extends Flow
{
    public function handle(): mixed
    {
        return $this->batch(PagedSource::class, 2)->using(FlakyItem::class)->tries(2)->run();
    }
}

final class FlakyParentFlow extends Flow
{
    public function handle(): mixed
    {
        return $this->child('flaky')->run();
    }
}

final class FlakyUndoneFlow extends Flow
{
    public function handle(): mixed
    {
        $this->action(AddOne::class, 1)->undoWith(AddOne::class, 1)->run();

        return $this->action(FlakyUpstream::class)->run();
    }
}

it('retries only the items of a batch that failed', function (): void {
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['batched' => FlakyBatchFlow::class]);

    $run = app(Impex::class)->run('batched')->refresh();
    expect($run->status)->toBe(RunStatus::Failed)->and(Calls::count('item'))->toBe(5);

    Calls::$options['upstream'] = 'up';

    expect(app(Impex::class)->retry($run)->refresh()->status)->toBe(RunStatus::Completed)
        ->and(Calls::count('item'))->toBe(6);
});

it('retries the child run a run failed on', function (): void {
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['flaky' => FlakyFlow::class, 'parent' => FlakyParentFlow::class]);

    $run = app(Impex::class)->run('parent')->refresh();
    expect($run->status)->toBe(RunStatus::Failed);

    Calls::$options['upstream'] = 'up';

    expect(app(Impex::class)->retry($run)->refresh()->status)->toBe(RunStatus::Completed)
        ->and($run->children()->count())->toBe(1);
});

it('starts the child a failed run never got to create', function (): void {
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['parent' => FlakyParentFlow::class]);

    $run = app(Impex::class)->run('parent')->refresh();
    expect($run->status)->toBe(RunStatus::Failed);

    Calls::$options['upstream'] = 'up';
    app(FlowRegistry::class)->register('flaky', FlakyFlow::class);

    expect(app(Impex::class)->retry($run)->refresh()->status)->toBe(RunStatus::Completed);
});

it('refuses to retry a run whose work was undone', function (): void {
    config()->set('queue.default', 'sync');
    config()->set('impex.flows', ['undone' => FlakyUndoneFlow::class]);

    $run = app(Impex::class)->run('undone')->refresh();

    expect(fn () => app(Impex::class)->retry($run))->toThrow(CannotRetryRunException::class, 'was rolled back')
        ->and($run->refresh()->status)->toBe(RunStatus::Failed);
});

it('fails a step whose worker keeps dying', function (): void {
    Queue::fake();
    $run = app(Impex::class)->run('flaky');
    app(Engine::class)->drive($run->id);
    $step = $run->steps()->sole();

    // One attempt allowed, two workers lost.
    $step->update(['status' => StepStatus::Running, 'attempts' => 2, 'lease_token' => 'x', 'leased_until' => Carbon::now()->subMinute()]);
    $this->artisan('impex:tick');

    expect($step->refresh()->status)->toBe(StepStatus::Failed)
        ->and($step->error['message'])->toContain('never came back');
});
