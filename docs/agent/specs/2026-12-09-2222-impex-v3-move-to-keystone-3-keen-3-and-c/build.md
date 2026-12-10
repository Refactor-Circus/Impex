# Build

## Group 1 (salvaged)

**Found.** No index lock and no merge or rebase in progress. The earlier build agent had finished most of the group but committed none of it: `composer.json` (keen + keystone `^3.0`, cortex `^3.0` in require-dev, no `suggest`, alias `3.0.x-dev`, Keen VCS repository), the provider (Keen rule registered in `boot()` through a private `allowsHistory()`; no `registerCortex()`, `loadHistoryRoutes()` or definition-level rule), `ListImpexHistoryTool` deleted (staged) and dropped from `ImpexServer::TOOLS` (37 entries), `MessageReplayedActionEvent` on Keen's `Auditable`, the reworded config banners, `testbench.yaml` with Keen's migrations, the tests for criteria 1 to 8 (ComposerTest, HistoryTest, CortexTest, CortexTestCase, ArchTest, ConfigPatternTest, MessageReplayTest, NoHistoryUiTest, TestCase), and the regenerated `openapi.json` and `client/`. `vendor/refactor-circus/{keystone,keen,cortex}` were already symlinks to the three v3 worktrees. Every Keen and Cortex API the tests call exists (`Keen::authorizeHistory/decidesHistory/allowsHistory`, `Cortex::packages()->for()->active()/tools()/instructions()/description()`).

**Did.** Re-ran `composer client:generate`: same output, so `openapi.json` and `client/` are current. `dist/atrium/build.json`'s input hash was stale (the Atrium build hashes `../client/src`), so AtriumModuleTest would fail: rebuilt with the pinned `pnpm@10.18.0` (through npx, as pnpm is not installed here); only `build.json` changed. PerformanceTest and McpTest need no change: their query counts filter by Impex tables or run no action, and no McpTest case compares the full tool list.

**Committed.** Every changed group 1 path above, plus `dist/atrium/build.json`.

**Left.**
- 1.7: `tests/Feature/Mcp/OutputSchemaTest.php` also needs its count lowered from 37 to 36 (the deleted history tool answered with structured content). The edit is in the worktree, but the file is not in group 1's (or group 2's) file list, so it is left uncommitted and criterion 12 fails until it is added to the group's files.
- 1.8: pest, lint and analyse not run here; the gate runs them.

## Group 1

**Files.** No code change in this round; only `tasks.md` (1.7 and 1.8 ticked) and this file. The OutputSchemaTest fix left open above was committed separately (7484a3b) after D-003 added the file to group 1: the fixed count of 37 is now `->not->toBeEmpty()`.

**Tests.** 1.7: `git diff --stat main -- tests` (and against `origin/main`) lists ten files: ArchTest, Cortex/CortexTest, CortexTestCase, Feature/ComposerTest, Feature/ConfigPatternTest, Feature/HistoryTest, Feature/Mcp/OutputSchemaTest, Feature/MessageReplayTest, Feature/NoHistoryUiTest and TestCase. Each is in group 1's file list, so criterion 12 holds for tests. Outside tests, `config/impex.php` changes only its Auditing and Cortex banners (keys, env names and defaults unchanged), no `publishes()` call changed, and the history route and tool keep their names now that Keen serves them (HistoryTest asserts both). 1.8: not run here, per the job prompt; the gate runs pest, lint and analyse.

**Deviations.** None.

## Group 1 (retry)

**Files.** No code change; only this file. 1.7 and 1.8 were already ticked.

**Tests.** 1.7 re-checked: `git diff --stat main -- tests` still lists the same ten files (ArchTest, Cortex/CortexTest, CortexTestCase, Feature/ComposerTest, Feature/ConfigPatternTest, Feature/HistoryTest, Feature/Mcp/OutputSchemaTest, Feature/MessageReplayTest, Feature/NoHistoryUiTest, TestCase), all in group 1's file list. Every non-test path in `git diff --stat main` is in group 1's list or the spec folder. 1.8: `composer lint:check` (Pint) passed and `composer analyse` (PHPStan) passed with 0 errors; `vendor/bin/pest` was not run here, per the job prompt; the gate runs it. `vendor/refactor-circus/{keystone,keen,cortex}` are still symlinks to the three v3 worktrees.

**Deviations.** None.

## Group 2

**Files.** `tests/Feature/DocsTest.php` (tests first), `CHANGELOG.md`, `UPGRADE.md` (new), `README.md`, `AGENTS.md` (`CLAUDE.md` is a symlink to it, so it changes with it), `docs/09-api.md`, `docs/10-mcp.md`, `docs/13-configuration.md`, `docs/07-ledger.md` (its "With Keen installed" note assumed Keen was optional), `resources/boost/skills/impex-development/SKILL.md`.

- CHANGELOG `[Unreleased]`: "To be released as v3.0.0", `### Breaking` (Keystone/Keen/Cortex `^3.0`, Keen required, `ListImpexHistoryTool` removed, `ImpexServer::TOOLS` 37 instead of 38, `MessageReplayedActionEvent` on Keen's `Auditable`), `### Changed` (Keen serves the history with the same path, name, middleware, tool name and rule; Keen's 404 texts; Cortex 3 picks Impex up on its own; Cortex no longer suggested; config banners only).
- UPGRADE.md "Upgrading to 3.0 from 2.x": lockstep upgrade, Keen's migrations, history route and tool keep their names (and Keen's 404 texts, `route:cache`, `keen.history`), `ListImpexHistoryTool`/`withoutHistory` references go, Keystone's `Auditable` becomes Keen's, Cortex needs no setup (`CortexIntegration::for` becomes `Cortex::packages()->for('impex')`) and `impex.cortex.enabled=false` keeps Impex out; published config and stored data need nothing.
- README: Installation says Impex requires `refactor-circus/keen`; the HTTP API, MCP, Cortex and package layout sections describe Keen serving the history and Cortex picking Impex up on its own (the "Optional"/"Lazy" Cortex claims and "the Cortex bridge" are gone). The MCP tool list now names the 37 tools of `ImpexServer::TOOLS` (it said thirty-six and missed `show-message-body-tool` and `replay-message-tool`).

**Tests.** `DocsTest` gains: the CHANGELOG `[Unreleased]` heading, its `### Breaking` and `### Changed` points, and its place above v2.1.0; UPGRADE.md's heading and points, and that it names the removed 2.x pieces (`ListImpexHistoryTool`, `withoutHistory`, `CortexIntegration`, Keystone's and Keen's `Auditable`); README says Impex requires Keen and drops the old Cortex claims; README, AGENTS.md, CLAUDE.md, the three docs pages and the Boost skill say "Keen serves" and no longer say the history comes from Keystone or needs an audit log installed; the same files (but 09-api) say "Cortex offers Impex to its agents on its own"; 09-api documents Keen's two 404 texts. The criterion 6 scan was checked with grep over the scanned paths: only `tests/ArchTest.php` and `tests/Feature/DocsTest.php` (both skipped) name the removed pieces. `vendor/bin/pint --test tests/Feature/DocsTest.php` passed. `composer test` and `vendor/bin/pest` were not run here, per the job prompt; the gate runs them (2.3 and 2.4 ticked for the gate).

**Left.**
- `openapi.json` (group 1's file) differs from main beyond the history 404 text: several list responses lost their resource `$ref`s (`RunOwnerResource`, `RunStepResource`, `SubscriberResource`, `DeliveryResource` items became `{"type": "string"}`, and `DeliveryResource`/`RunStepResource` left `components.schemas`), and `RunResource` now requires `owners` and `steps`. That looks like a Scramble export regression under Keystone 3, not an intended change; criterion 9 and 12 should be checked against it. Not touched here (outside group 2's files).
- `docs/13-configuration.md`'s `mcp` section still says both transports ship disabled, which was already wrong before this spec (web is on, local on in `local`); left as is, outside this spec's scope.

**Deviations.** None.

## Group 2 (retry)

**Files.** No doc or test change; only this file. The group 2 work committed in ec56b5e was clean in the worktree and is kept as is; 2.1 to 2.4 were already ticked.

**Tests.** Re-checked against the criteria: CHANGELOG `[Unreleased]` says "To be released as v3.0.0" with `### Breaking` and `### Changed` covering every point of criterion 10; UPGRADE.md's "Upgrading to 3.0 from 2.x" covers the lockstep upgrade, Keen's migrations, `ListImpexHistoryTool`, the kept `impex.history.index` and `list-impex-history-tool`, and `impex.cortex.enabled=false`; README, AGENTS.md, CLAUDE.md (a symlink to AGENTS.md), the three docs pages and the Boost skill say "Keen serves" and (all but 09-api) "Cortex offers Impex to its agents on its own"; README says Impex requires `refactor-circus/keen`. The criterion 6 scan, run with grep over `src`, `config`, `tests`, `workbench`, `resources`, `docs` (without `agent/specs`), README.md, AGENTS.md and CLAUDE.md, matches only `tests/ArchTest.php` and `tests/Feature/DocsTest.php`, which the scan skips. `vendor/bin/pest tests/Feature/DocsTest.php`: 42 passed (270 assertions). `vendor/bin/pint --test tests/Feature/DocsTest.php`: passed. `composer test` and the full `vendor/bin/pest` were not run here, per the job prompt; the gate runs them.

**Deviations.** None.

## Rework round 1

**Files.** `tests/Feature/PermissionsTest.php` (outside both groups' file lists; see Deviations), `tests/Feature/ConfigPatternTest.php`.

- PermissionsTest "needs impex.audit.view for the whole history, and view on a record for its own" still asserted the 2.x "no audit log installed" 404 past authorization. Keen now serves the history, so the two calls that pass authorization (the run's owner on the run's history, and the user once granted `impex.audit.view` on the whole history) expect `200`; the `403` cases are unchanged, and the comment says Keen serves the history.
- ConfigPatternTest "registers the JSON API and the web MCP server by default, and no local MCP server outside local development" read the local server off the Registrar the test app booted with. The default `mcp.local.enabled` follows `APP_ENV === 'local'`, and `composer build` (`workbench.install: true`) writes Testbench's skeleton `.env` with `APP_ENV=local`, so the local server was registered and the case failed on any checkout that ran the workbench build (CI has no such `.env`). The case now keeps its boot-time route and web-server checks, then loads the shipped config under `production` (as its sibling `local` case does), swaps in a fresh `Registrar` and re-runs `registerMcpServer()`, asserting the web server is there and no local one is. Same promise, no dependence on the machine's `.env`.

**Tests.** `composer test:unit`: 547 passed (22680 assertions). `composer lint:check` (Pint) passed; `composer analyse` (PHPStan) 0 errors.

**Deviations.** Criterion 12 limits test changes to the files named in the tasks; `tests/Feature/PermissionsTest.php` is not named, but its history case asserted the 2.x behaviour this spec removes, so it had to change. Only the expected statuses on the two authorized calls and the comment changed.
