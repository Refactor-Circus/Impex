# Shape: Impex v3: move to Keystone 3, Keen 3 and Cortex 3

Ticket: [#27](https://github.com/Refactor-Circus/Impex/issues/27). Release: v3.0.0 (the suite moves major together).

## Scope

- Composer: `refactor-circus/keystone` `^3.0`; `refactor-circus/keen` `^3.0` in `require`; `refactor-circus/cortex` `^3.0` in `require-dev` only, dropped from `suggest`; `extra.branch-alias.dev-main` `3.0.x-dev`.
- `ImpexServiceProvider`: drop `registerCortex()` and `loadHistoryRoutes()`; move the history rule from `definition()`'s `authorizeHistory()` to `Keen::authorizeHistory('impex', …)` in `boot()`, same closure.
- Delete `Mcp\Tools\ListImpexHistoryTool` and its `ImpexServer::TOOLS` entry (Keen adds `list-impex-history-tool`).
- `MessageReplayedActionEvent` implements Keen's `Auditable`.
- Tests: Keen loaded in `TestCase` with its migrations; `HistoryTest`, `CortexTest`, `MessageReplayTest`, `ComposerTest`, `DocsTest` follow; the brief's grep finds nothing outside the upgrade notes.
- Config: keep `audit` and `cortex` sections and their keys; reword their banners.
- `openapi.json` and `client/` regenerated (the history operation is now Keen's controller).
- CHANGELOG, new UPGRADE.md, README, `docs/`, AGENTS.md, CLAUDE.md, Boost skill.

## Decisions

- **Keen goes in `require`.** Impex emits an `Auditable` event (`MessageReplayedActionEvent`, its audit context carries the replay id and edit diff) and has its own history rule (whole history needs `impex.audit.view`). Both need Keen's API (Keen UPGRADE "Steps for packages" 1, brief item 3).
- **Cortex stays dev-only.** Cortex v3 pulls Impex from the registry; `tests/Cortex/CortexTest.php` still needs it (Cortex UPGRADE, "Suite packages").
- **The test case loads Keen everywhere.** Keen is a hard dependency, so every test runs with it installed, as an application does. Query-count tests keep their counts; if Keen's recording adds queries to a counted path, the test turns `impex.audit.enabled` off rather than raising the count.
- **Public API change is limited to what the removals force:** `ListImpexHistoryTool` removed and `ImpexServer::TOOLS` loses that entry (38 → 37). Route names and paths, tool names, config keys, events, publish tags and the history rule are unchanged.
- **The `audit`/`cortex` config sections stay** with their keys and defaults: Keen and Cortex read them.

## Context

- Keystone 3.0, Keen 3.0 and Cortex 3.0 are built in open PRs (Keystone #21, Keen #15, Cortex #24), not tagged. This job installs them from their worktrees through a gitignored `composer.local.json`.
- Downstream: Roster, Showroom, Spotlight, Troupe and RingMaster depend on Impex. None references `ListImpexHistoryTool` or `ImpexServer::TOOLS`; Showroom keeps a copy of Impex's schema types (`atrium/types/impex-schema.d.ts`) that its own v3 job refreshes.
- Keen's history route answers different 404 texts (`No audit log is available.`, `Auditing is turned off for this package.`) from Keystone 2.1's (`No audit log is installed. …`).

## Standards

architecture/dependencies (as rewritten by Standards PR #4: require the siblings the package integrates with), architecture/public-api, architecture/service-providers, architecture/configuration, http/authorization, http/routes, testing/arch-tests, testing/test-layers.
