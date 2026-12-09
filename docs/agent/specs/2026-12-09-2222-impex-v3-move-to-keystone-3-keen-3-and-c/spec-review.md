# Spec review (fallback mode, round 1)

One reviewer, three lenses in turn. No architectural questions for the user.

## Scope

- Checked every Keystone UPGRADE row against Impex: `registerCortex()`, `loadHistoryRoutes()`, `ListHistoryTool` subclass, `authorizeHistory()`, `Auditable` import and `routes.middleware` apply; `withoutHistory()` only in CortexTest; `->audits()` only in HistoryTest; no `UnauditedActionEvent`, `CortexIntegration` in `src/` or `ConfigShape` change needed. All are covered by criteria 2 to 8.
- Confirmed no dependent (Roster, Showroom, Spotlight, Troupe, RingMaster) references `ListImpexHistoryTool` or `ImpexServer::TOOLS`; Showroom's copied schema types are out of scope.
- Added the workbench migrations (`testbench.yaml`) to Design so `composer build` keeps working with Keen auto-discovered.

## Risk

- Added the risk that Keen recording in every test changes query-count tests, with the rule (turn auditing off for the case, never raise the count).
- Added the merge-order risk (Keystone/Keen/Cortex must be tagged first) and the new hard dependency and migrations for applications, both carried into UPGRADE.md (criterion 10).
- Noted Keen's 404 texts differ from Keystone 2.1's, which changes `openapi.json`/`client/` (criterion 9) and is listed under Changed.

## Testability

- Criterion 3: Impex's tools sit behind ToolSearch, so `tools/list` would not show them; reworded to the server context's tools, and to check the flip in one process.
- Criterion 4: replaced "after a message replay" (heavy fixture) with an action through the API.
- Criterion 6: the scan would match `DocsTest.php`, which must name the removed class to check UPGRADE.md; the scan now skips it.
- Criterion 12 is checked by diffing `tests/` against `main` for files not named in tasks.md.
