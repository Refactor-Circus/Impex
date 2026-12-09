# Tasks: Impex v3: move to Keystone 3, Keen 3 and Cortex 3

Builds against the unreleased Keystone, Keen and Cortex v3 in their job worktrees (`Keystone--2026-12-09-1718-…`, `Keen--2026-12-09-1728-…`, `Cortex--2026-12-09-1729-…`), installed through the gitignored `composer.local.json` in this worktree: `COMPOSER=composer.local.json composer update`. Never run `composer local:install`/`local:update`; never commit `composer.local.json`. If a v3 API this spec names is missing, stop: do not add it here. Design questions: take the most conservative option consistent with spec.md, record it in `decisions.md`, continue.

## Group 1: Move to Keystone 3, Keen 3 and Cortex 3
depends on: none
files: composer.json, composer.local.json, testbench.yaml, src/ImpexServiceProvider.php, src/Mcp/ImpexServer.php, src/Mcp/Tools/ListImpexHistoryTool.php, src/Domains/Message/Events/MessageReplayedActionEvent.php, config/impex.php, tests/TestCase.php, tests/CortexTestCase.php, tests/Cortex/CortexTest.php, tests/ArchTest.php, tests/Feature/ComposerTest.php, tests/Feature/HistoryTest.php, tests/Feature/MessageReplayTest.php, tests/Feature/NoHistoryUiTest.php, tests/Feature/ConfigPatternTest.php, tests/Feature/PerformanceTest.php, tests/Feature/McpTest.php, openapi.json, client/, dist/atrium/
criteria: 1, 2, 3, 4, 5, 6, 7, 8, 9, 12

- [ ] 1.1 Write tests. `ComposerTest` (criterion 1): suite `require` is exactly keen + keystone at `^3.0`, cortex `^3.0` in `require-dev`, not in `suggest`, branch alias `3.0.x-dev` (replace the "requires keystone and no other suite package" case). `HistoryTest` (criteria 2, 3, 4): `Keen::allowsHistory('impex', …)` cases for whole history with/without `impex.audit.view`, guest, model subject (`view`), class-string subject (`viewAny`); `ImpexServer::TOOLS` count 37 with no history tool; Keen's `list-impex-history-tool` in the server context's tools while auditing, gone after `impex.audit.enabled` false; `GET /impex/history` named `impex.history.index` with `impex.routes.middleware`, 200 with an entry after creating a channel through the API, 403, 401, 404 `Auditing is turned off for this package.`. `MessageReplayTest` (criterion 5) imports Keen's `Auditable`. `CortexTest` (criterion 7) per spec, `ImpexServer::TOOLS` instead of `withoutHistory()`, `Cortex::packages()->for('impex')` instead of `CortexIntegration`. `ArchTest` (criterion 6): the removed-name scan over the listed paths (skipping itself and `tests/Feature/DocsTest.php`) and `arch()->expect('RefactorCircus\Impex')->not->toUse('RefactorCircus\Cortex')`. `ConfigPatternTest` (criterion 8): the `audit` and `cortex` sections' keys and defaults, `routes.middleware` default.
- [ ] 1.2 Edit `composer.json` (criterion 1). Install: `COMPOSER=composer.local.json composer update --no-interaction`; check `vendor/refactor-circus/{keystone,keen,cortex}` are symlinks to the v3 worktrees.
- [ ] 1.3 `ImpexServiceProvider`: drop `registerCortex()`, `loadHistoryRoutes()` and `authorizeHistory()` from `definition()`; register the same rule with `Keen::authorizeHistory('impex', …)` in `boot()`; update the docblocks. Delete `ListImpexHistoryTool` and its `TOOLS` entry and import. Switch `MessageReplayedActionEvent` to Keen's `Auditable`.
- [ ] 1.4 `config/impex.php`: reword the Auditing and Cortex banners (criterion 8); keys, env names and defaults unchanged.
- [ ] 1.5 `tests/TestCase.php`: add `KeenServiceProvider` and Keen's migrations; `CortexTestCase` as Design says. `testbench.yaml`: add Keen's migrations. `NoHistoryUiTest` comment. If a query-count case in `PerformanceTest` grows, set `impex.audit.enabled` false for that case (never raise the count); if a `McpTest` case compares the full tool list, compare against `ImpexServer::TOOLS`.
- [ ] 1.6 `composer client:generate`; commit `openapi.json` and `client/`. Run `pnpm -C atrium install && pnpm -C atrium build`; commit `dist/atrium/` only if it changed (criterion 9).
- [ ] 1.7 Check criterion 12: `git diff --stat main -- tests` lists only files named in this group or Group 2.
- [ ] 1.8 Run vendor/bin/pest, composer lint:check and composer analyse; all green.

## Group 2: Docs, upgrade guide and release gate
depends on: 1
files: CHANGELOG.md, UPGRADE.md, README.md, AGENTS.md, CLAUDE.md, docs/09-api.md, docs/10-mcp.md, docs/13-configuration.md, docs/07-ledger.md, resources/boost/skills/impex-development/SKILL.md, tests/Feature/DocsTest.php
criteria: 6, 10, 11, 13

- [ ] 2.1 Write tests in `DocsTest` (criteria 10, 11): CHANGELOG `[Unreleased]` says "To be released as v3.0.0" with `### Breaking` and `### Changed`; UPGRADE.md has "Upgrading to 3.0 from 2.x" naming `ListImpexHistoryTool`, Keen's migrations, `list-impex-history-tool`, `impex.history.index` and `impex.cortex.enabled`; README says Impex requires `refactor-circus/keen`.
- [ ] 2.2 Write CHANGELOG.md, UPGRADE.md, and update README.md, the three docs pages (and `docs/07-ledger.md` if its Keen note is wrong now), AGENTS.md, CLAUDE.md and the Boost skill (criterion 11); the ArchTest scan (criterion 6) passes over them.
- [ ] 2.3 Run `composer test` (PHPStan, Pint, type coverage 100%, Pest) (criterion 13).
- [ ] 2.4 Run vendor/bin/pest; all green.
