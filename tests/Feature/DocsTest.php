<?php

declare(strict_types=1);

/*
 * The docs promise what v2.0.0 changed: Impex is a JSON API plus an MCP
 * server, described by `openapi.json` and the `@refactor-circus/impex-client`
 * package, with Atrium v2 as the optional UI. The CHANGELOG carries the
 * upgrade note, and no doc still tells a host to install or configure Atrium
 * through Impex.
 *
 * They also promise what v3.0.0 changes: Keen (a dependency) serves Impex's
 * history under the same route, tool name and rule, and Cortex 3 offers Impex
 * to its agents on its own. The CHANGELOG and UPGRADE.md say how to move, and
 * UPGRADE.md names the 2.x pieces that are gone (which tests/ArchTest.php
 * keeps out of every other doc).
 */

function packageDoc(string $path): string
{
    $contents = file_get_contents(dirname(__DIR__, 2).'/'.$path);

    expect($contents)->toBeString();

    return (string) $contents;
}

/**
 * The text of one `##` section of a doc, from its heading to the next `##`
 * heading (or the end).
 */
function docSection(string $path, string $heading): string
{
    $contents = packageDoc($path);
    $start = strpos($contents, $heading);

    expect($start)->toBeInt();

    $start = (int) $start;
    $next = strpos($contents, "\n## ", $start + strlen($heading));

    return $next === false ? substr($contents, $start) : substr($contents, $start, $next - $start);
}

/**
 * The text of one `###` subsection inside a section, up to the next `###`.
 */
function docSubsection(string $section, string $heading): string
{
    $start = strpos($section, $heading);

    expect($start)->toBeInt();

    $start = (int) $start;
    $next = strpos($section, "\n### ", $start + strlen($heading));

    return $next === false ? substr($section, $start) : substr($section, $start, $next - $start);
}

it('announces v3.0.0 under Unreleased in the CHANGELOG, above v2.1.0', function (): void {
    $changelog = packageDoc('CHANGELOG.md');
    $unreleased = docSection('CHANGELOG.md', '## [Unreleased]');

    expect($unreleased)
        ->toContain('To be released as v3.0.0')
        ->toContain('### Breaking')
        ->toContain('### Changed')
        ->and(strpos($changelog, '## [Unreleased]'))->toBeLessThan(strpos($changelog, '## [v2.1.0]'));
});

it('lists the v3.0.0 breaking changes in the CHANGELOG', function (): void {
    $breaking = docSubsection(docSection('CHANGELOG.md', '## [Unreleased]'), '### Breaking');

    expect($breaking)
        ->toContain('refactor-circus/keystone')
        ->toContain('refactor-circus/keen')
        ->toContain('refactor-circus/cortex')
        ->toContain('^3.0')
        ->toContain('ListImpexHistoryTool')
        ->toContain('ImpexServer::TOOLS')
        ->toContain('37');
});

it('lists the v3.0.0 changes in the CHANGELOG', function (): void {
    $changed = docSubsection(docSection('CHANGELOG.md', '## [Unreleased]'), '### Changed');

    expect($changed)
        ->toContain('GET impex/history')
        ->toContain('impex.history.index')
        ->toContain('list-impex-history-tool')
        ->toContain('impex.audit.view')
        ->toContain('Auditing is turned off for this package.')
        ->toContain('No audit log is available.')
        ->toContain('Cortex')
        ->toContain('suggest');
});

it('has an UPGRADE guide from 2.x to 3.0', function (): void {
    expect(docSection('UPGRADE.md', '## Upgrading to 3.0 from 2.x'))
        ->toContain('lockstep')
        ->toContain('refactor-circus/keen')
        ->toContain("Keen's migrations")
        ->toContain('php artisan migrate')
        ->toContain('impex.audit.enabled')
        ->toContain('impex.history.index')
        ->toContain('GET impex/history')
        ->toContain('list-impex-history-tool')
        ->toContain('impex.cortex.enabled')
        ->toContain('ImpexServer::TOOLS');
});

it('names the removed 2.x pieces in the UPGRADE guide', function (string $name): void {
    expect(docSection('UPGRADE.md', '## Upgrading to 3.0 from 2.x'))->toContain($name);
})->with([
    'ListImpexHistoryTool',
    'withoutHistory',
    'CortexIntegration',
    'RefactorCircus\Keystone\Audit\Contracts\Auditable',
    'RefactorCircus\Keen\Audit\Contracts\Auditable',
]);

it('says in the README that Impex requires Keen and that Cortex needs no setup', function (): void {
    expect(packageDoc('README.md'))
        ->toContain('Impex requires [`refactor-circus/keen`]')
        ->not->toContain('Cortex is not a dependency')
        ->not->toContain('the Cortex bridge');
});

it('describes history as served by Keen', function (string $path): void {
    expect(packageDoc($path))
        ->toContain('Keen serves')
        ->not->toContain('comes from refactor-circus/keystone')
        ->not->toContain('No audit log is installed')
        ->not->toContain('once an audit log is installed');
})->with([
    'README.md',
    'AGENTS.md',
    'CLAUDE.md',
    'docs/09-api.md',
    'docs/10-mcp.md',
    'docs/13-configuration.md',
    'resources/boost/skills/impex-development/SKILL.md',
]);

it('describes Cortex as picking Impex up on its own', function (string $path): void {
    expect(packageDoc($path))
        ->toContain('Cortex offers Impex to its agents on its own')
        ->not->toContain('Cortex is optional')
        ->not->toContain('Cortex is not a dependency');
})->with([
    'README.md',
    'AGENTS.md',
    'CLAUDE.md',
    'docs/10-mcp.md',
    'docs/13-configuration.md',
    'resources/boost/skills/impex-development/SKILL.md',
]);

it('documents the 404 answers Keen gives on the history route', function (): void {
    expect(packageDoc('docs/09-api.md'))
        ->toContain('Auditing is turned off for this package.')
        ->toContain('No audit log is available.')
        ->toContain('impex.history.index');
});

it('describes the API, the OpenAPI document, the client and Atrium v2 in the README', function (): void {
    expect(packageDoc('README.md'))
        ->toContain('openapi.json')
        ->toContain('@refactor-circus/impex-client')
        ->toContain('client:generate')
        ->toContain('impex/stats')
        ->toContain('impex/search')
        ->toContain('impex/settings-summary')
        ->toContain('Atrium 2.1')
        ->toContain('auth:api');
});

it('drops the Atrium install and config instructions from the README', function (): void {
    expect(packageDoc('README.md'))
        ->not->toContain('composer require refactor-circus/atrium')
        ->not->toContain('impex.atrium.')
        ->not->toContain('without-atrium');
});

it('carries the v2.0.0 upgrade note in the CHANGELOG', function (): void {
    expect(packageDoc('CHANGELOG.md'))
        ->toContain('## [v2.0.0]')
        ->toContain('impex.ui.enabled')
        ->toContain('impex.atrium.features')
        ->toContain('impex.atrium.show_all')
        ->toContain('impex.atrium.run_link.screens')
        ->toContain('atrium.integrations.impex')
        ->toContain('ImpexSupportFeature')
        ->toContain('impex-views')
        ->toContain('impex-lang')
        ->toContain('D-006')
        ->toContain('impex/stats')
        ->toContain('impex/search')
        ->toContain('impex/settings-summary')
        ->toContain('@refactor-circus/impex-client');
});

it('keeps the v2.0.0 note above the v0.1.0 release', function (): void {
    $changelog = packageDoc('CHANGELOG.md');

    expect(strpos($changelog, '## [v2.0.0]'))->toBeLessThan(strpos($changelog, '## [v0.1.0]'));
});

it('names the client regeneration command and no Atrium layer in the agent docs', function (string $path): void {
    expect(packageDoc($path))
        ->toContain('client:generate')
        ->toContain('openapi.json')
        ->not->toContain('src/Atrium')
        ->not->toContain('registerAtriumPlugin')
        ->not->toContain('impex.atrium.')
        ->not->toContain('without-atrium');
})->with([
    'AGENTS.md',
    'resources/boost/skills/impex-development/SKILL.md',
]);

it('documents the three dashboard endpoints and the client in the API doc', function (): void {
    expect(packageDoc('docs/09-api.md'))
        ->toContain('GET impex/stats')
        ->toContain('impex.stats.show')
        ->toContain('GET impex/search')
        ->toContain('impex.search.index')
        ->toContain('GET impex/settings-summary')
        ->toContain('impex.settings-summary.show')
        ->toContain('openapi.json')
        ->toContain('@refactor-circus/impex-client')
        ->toContain('client:generate');
});

it('points the dashboard doc at Atrium 2.1', function (): void {
    expect(packageDoc('docs/11-dashboard.md'))
        ->toContain('Atrium 2.1')
        ->toContain('auth:api')
        ->toContain('atrium.integrations.impex')
        ->toContain('@refactor-circus/impex-client')
        ->not->toContain('composer require refactor-circus/atrium')
        ->not->toContain('impex.atrium.')
        ->not->toContain('impexCan')
        ->not->toContain('without-atrium');
});

it('drops the Atrium keys and steps from the remaining docs', function (string $path): void {
    expect(packageDoc($path))
        ->not->toContain('composer require refactor-circus/atrium')
        ->not->toContain('impex.atrium.')
        ->not->toContain('impex.ui.enabled')
        ->not->toContain('atrium-assets')
        ->not->toContain('viewAtrium')
        ->not->toContain('impex-views')
        ->not->toContain('impex-lang')
        ->not->toContain('ImpexSupportFeature');
})->with([
    'README.md',
    'AGENTS.md',
    'resources/boost/skills/impex-development/SKILL.md',
    'docs/README.md',
    'docs/01-installation.md',
    'docs/08-ownership.md',
    'docs/09-api.md',
    'docs/11-dashboard.md',
    'docs/13-configuration.md',
]);

it('documents no ui or atrium config section', function (): void {
    expect(packageDoc('docs/13-configuration.md'))
        ->not->toContain('## `ui`')
        ->not->toContain('## `atrium`')
        ->toContain('openapi.json');
});
