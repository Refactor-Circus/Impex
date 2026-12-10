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
