<?php

declare(strict_types=1);

/*
 * Impex requires Keystone 3 and Keen 3 from the suite: Keen records Impex's
 * changes and serves its history. Cortex 3 picks Impex up on its own, so it
 * is only a development dependency, for tests/Cortex, and never a
 * suggestion. The dashboard is Atrium v2's, so neither Atrium nor
 * PennantPlus is a dependency, a suggestion or a conflict, and Showroom never
 * is. Impex ships its Atrium front-end module as built JavaScript plus its
 * integration manifest and declares them in `extra.atrium`, which Atrium
 * reads from Composer's metadata: still no dependency.
 */

/**
 * @return array<string, mixed>
 */
function impexComposer(): array
{
    /** @var array<string, mixed> $composer */
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    return $composer;
}

/**
 * @return array<string, mixed>
 */
function impexComposerSection(string $section): array
{
    /** @var array<string, mixed> $entries */
    $entries = impexComposer()[$section] ?? [];

    return $entries;
}

it('requires keen and keystone 3 and no other suite package', function (): void {
    $suite = array_filter(
        impexComposerSection('require'),
        fn (string $package): bool => str_starts_with($package, 'refactor-circus/'),
        ARRAY_FILTER_USE_KEY,
    );

    expect($suite)->toBe([
        'refactor-circus/keen' => '^3.0',
        'refactor-circus/keystone' => '^3.0',
    ]);
});

it('needs cortex 3 only to test against it, and never suggests it', function (): void {
    expect(impexComposerSection('require-dev')['refactor-circus/cortex'] ?? null)->toBe('^3.0')
        ->and(impexComposerSection('require'))->not->toHaveKey('refactor-circus/cortex')
        ->and(impexComposerSection('suggest'))->not->toHaveKey('refactor-circus/cortex');
});

it('has no suggest key, since cortex was its only suggestion', function (): void {
    expect(impexComposer())->not->toHaveKey('suggest');
});

it('aliases main as the 3.0 branch', function (): void {
    /** @var array{branch-alias?: array{dev-main?: string}} $extra */
    $extra = impexComposerSection('extra');

    expect($extra['branch-alias']['dev-main'] ?? null)->toBe('3.0.x-dev');
});

it('never names atrium as a dependency, suggestion or conflict', function (string $section): void {
    expect(impexComposerSection($section))->not->toHaveKey('refactor-circus/atrium');
})->with(['require', 'require-dev', 'suggest', 'conflict']);

it('declares only its built atrium module in extra, with no atrium plugin', function (): void {
    expect(impexComposerSection('extra')['atrium'] ?? null)->toBe([
        'key' => 'impex',
        'integration' => 'dist/atrium/integration.json',
        'scripts' => ['dist/atrium/atrium.js'],
        'styles' => ['dist/atrium/atrium.css'],
    ]);
});

it('never names pennantplus as a dev dependency or suggestion', function (string $section): void {
    expect(impexComposerSection($section))->not->toHaveKey('refactor-circus/pennantplus');
})->with(['require-dev', 'suggest']);

it('never depends on showroom', function (string $section): void {
    expect(impexComposerSection($section))->not->toHaveKey('refactor-circus/showroom');
})->with(['require', 'require-dev', 'suggest']);

it('has no no-atrium suite, and composer test does not run one', function (): void {
    /** @var array<string, list<string>> $scripts */
    $scripts = impexComposerSection('scripts');

    expect($scripts)->not->toHaveKey('test:without-atrium')
        ->and($scripts['test'])->not->toContain('@test:without-atrium')
        ->and($scripts['test'])->toContain('@test:unit');
});

it('exports the OpenAPI document with scramble, a development dependency', function (): void {
    expect(impexComposerSection('require-dev'))->toHaveKey('dedoc/scramble')
        ->and(impexComposerSection('require'))->not->toHaveKey('dedoc/scramble');
});
