Risk: high

## What changed
- Dependencies: `composer.json` now requires Keen `^3.0` and Keystone `^3.0`, needs Cortex `^3.0` only in `require-dev`, no longer suggests Cortex, and aliases main as `3.0.x-dev`.
- Provider and MCP: `ImpexServiceProvider` drops `registerCortex()`, `loadHistoryRoutes()` and the history rule in `definition()`. It registers the rule in `boot()` with `Keen::authorizeHistory('impex', ...)`. `ListImpexHistoryTool` is deleted, so `ImpexServer::TOOLS` has 37 entries.
- Events and config: `MessageReplayedActionEvent` implements Keen's `Auditable`. The `audit` and `cortex` banners in `config/impex.php` are reworded, with no key changes.
- Generated files: `openapi.json`, `client/` and `dist/atrium/build.json` are regenerated. The 404 texts on `/impex/history` are now Keen's.
- Docs: CHANGELOG (Breaking and Changed), a new UPGRADE.md, README, `docs/*`, AGENTS.md and the Boost skill.
- Tests: Keen is loaded in `TestCase` and `testbench.yaml`. New arch scans, `ComposerTest`, `DocsTest` and a rewritten `HistoryTest` and `CortexTest`.

## Why
Impex moves to Keystone 3, Keen 3 and Cortex 3 for v3.0.0 (ticket #27). Keen now serves history and Cortex finds Impex on its own. The route, tool name and rule stay the same. Decisions that shaped it:
- D-001: tests load Keen in the base `TestCase`, and `src/` has no runtime guard for Keen.
- D-002: `impex.audit.view` stays, registered with Keen.
- D-003: `OutputSchemaTest`'s fixed count of 37 becomes `->not->toBeEmpty()`.

## Look at
- `src/ImpexServiceProvider.php:65`: the history rule registered in `boot()`. It must keep the same meaning for the whole history, a model subject and a class-string subject.
- `composer.json`: the dependency changes and the `suggest` removal. Impex now hard-requires Keen.
- `src/Mcp/ImpexServer.php`: the `TOOLS` list and docblock after the history group is dropped.
- `openapi.json` and `client/src/schema.d.ts`: the 404 text changes and the removed schema. Check that `impex.history.index` is still described.
- `UPGRADE.md` and `CHANGELOG.md`: the breaking changes are stated accurately.

## Tested
- Criterion 1: `ComposerTest`.
- Criteria 2, 3 and 4: `HistoryTest` covers `Keen::allowsHistory`, the 37 tools, Keen's tool appearing only while auditing, and the 200/403/401/404 route cases.
- Criterion 5: `MessageReplayTest`.
- Criterion 6: `ArchTest`.
- Criterion 7: `tests/Cortex/CortexTest.php`.
- Criterion 8: `ConfigPatternTest`.
- Criterion 9: `OpenApiTest`, `ClientTest` and `AtriumModuleTest`.
- Criteria 10 and 11: `DocsTest`.
- Round 2 gate: PASS. PHPStan, Pint and type coverage 100% pass, and Pest passes 547 tests.

## Risks
- Unreleased dependencies: Keystone, Keen and Cortex 3.0 must be tagged `v3.0.0` before this merges, or `^3.0` does not resolve.
- Breaking for applications: Keen is now a hard dependency and its migrations must run. Keen records Impex changes by default. This is a public contract and dependency change.
- Consumers (RingMaster, Roster, Showroom, Troupe) must move to v3 in lockstep. Showroom's copy of the schema types is out of scope.
- The 404 texts on `/impex/history` change, which changes the OpenAPI document and the client.
- Keen records every action in tests. Query-count tests turn auditing off where needed.
- Nits: 0. No findings are left open.
