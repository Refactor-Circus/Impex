# Impex v3: move to Keystone 3, Keen 3 and Cortex 3

Ticket: [#27](https://github.com/Refactor-Circus/Impex/issues/27). Release: v3.0.0.

## Goal

Impex builds on Keystone 3.0, Keen 3.0 and Cortex 3.0 and can be released as v3.0.0. Its history keeps the same route, tool name and rule, now served by Keen; Cortex picks Impex up on its own. Nothing else in Impex's public API changes.

## Acceptance criteria

1. `composer.json`: `require` names exactly `refactor-circus/keen` `^3.0` and `refactor-circus/keystone` `^3.0` from the suite; `require-dev` has `refactor-circus/cortex` `^3.0`; `suggest` does not name `refactor-circus/cortex` (the key is removed when empty); `extra.branch-alias.dev-main` is `3.0.x-dev`. `tests/Feature/ComposerTest.php` asserts each.
2. `ImpexServiceProvider` calls neither `registerCortex()` nor `loadHistoryRoutes()`, and `definition()` sets no history rule. `boot()` registers Impex's rule with `Keen::authorizeHistory('impex', …)`, unchanged in meaning. `tests/Feature/HistoryTest.php` asserts through `Keen::allowsHistory('impex', $user, $subject)`: a user with `impex.audit.view` may read the whole history (`null` subject); a user without it may not; a guest may not; a model subject needs `view` on it; a class-string subject (deleted record) needs `viewAny` on the class.
3. `src/Mcp/Tools/ListImpexHistoryTool.php` is deleted. `ImpexServer::TOOLS` has 37 entries and none is a history tool. `ImpexServer`'s tools (`(new ImpexServer(new FakeTransporter))->createContext()->tools()`, the ToolSearch catalog) include a tool named `list-impex-history-tool` (Keen's) while Impex audits, and none after `impex.audit.enabled` is set to false in the same process (`HistoryTest`).
4. `GET /impex/history` is still named `impex.history.index`, behind `impex.routes.middleware`. After an Impex action through the API (for example creating a channel) a user with `impex.audit.view` gets `200` with an entry for it in `data`; a user without it gets `403`; a guest `401`; with `impex.audit.enabled` false it answers `404` `Auditing is turned off for this package.` (`HistoryTest`).
5. `MessageReplayedActionEvent` implements `RefactorCircus\Keen\Audit\Contracts\Auditable`; `tests/Feature/MessageReplayTest.php` checks against that contract.
6. No file under `src/`, `config/`, `tests/`, `workbench/`, `resources/` or `docs/` (except `docs/agent/specs/`), nor README.md, AGENTS.md or CLAUDE.md, contains `Keystone\Audit`, `Keystone\Cortex`, `Keystone\Contracts\UnauditedActionEvent`, `ListHistoryTool`, `ListImpexHistoryTool`, `withoutHistory`, `loadHistoryRoutes`, `registerCortex`, `CortexIntegration` or `->audits(`. A test in `tests/ArchTest.php` scans for them (skipping itself and `tests/Feature/DocsTest.php`, which checks UPGRADE.md names them), and an arch rule says `RefactorCircus\Impex` does not use `RefactorCircus\Cortex`.
7. `tests/TestCase.php` loads `KeenServiceProvider` and Keen's migrations; `tests/CortexTestCase.php` loads Cortex 3. `tests/Cortex/CortexTest.php` asserts: Cortex registers the `impex` server with its declared instructions; every `ImpexServer::TOOLS` name is in Cortex's `ToolRegistry` tagged `impex`; published instruction and description overrides are served to MCP clients and agents; an agent can call an Impex tool; with `impex.cortex.enabled` false, `Cortex::packages()->for('impex')->active()` is false and no Impex tool or override is offered. No test uses `Server::withoutHistory()` or `CortexIntegration`.
8. `config/impex.php` keeps the `audit` (`enabled`) and `cortex` (`enabled`, `server`, `tools`) sections with their env names and defaults; their banners say Keen records Impex's changes and serves `GET /impex/history` and `list-impex-history-tool`, and that Cortex offers Impex to its agents on its own. `impex.routes.middleware` still defaults to `['api', 'auth:api']`. `ConfigPatternTest` passes against Keystone 3's `ConfigShape`.
9. `openapi.json` and `client/` are regenerated (`composer client:generate`) and still describe `impex.history.index`; `OpenApiTest` and `ClientTest` pass. `dist/atrium/` is rebuilt only if the build output changes, and `AtriumModuleTest` passes.
10. CHANGELOG.md `[Unreleased]` says "To be released as v3.0.0" and has `### Breaking` (Keystone/Keen/Cortex `^3.0`, Keen required, `ListImpexHistoryTool` removed, `TOOLS` count) and `### Changed` (history served by Keen with the same path, name, tool name and rule; Keen's 404 texts; Cortex registration automatic; Cortex no longer suggested). A new UPGRADE.md has "Upgrading to 3.0 from 2.x": upgrade the suite in lockstep, run Keen's migrations, references to `ListImpexHistoryTool` go, the history route and tool keep their names, Cortex needs no setup and `impex.cortex.enabled=false` keeps Impex out. `tests/Feature/DocsTest.php` asserts the headings and these points.
11. README.md, `docs/09-api.md`, `docs/10-mcp.md`, `docs/13-configuration.md`, AGENTS.md, CLAUDE.md and `resources/boost/skills/impex-development/SKILL.md` describe history as served by Keen (a dependency, always installed) and Cortex as picking Impex up on its own; README states Impex requires Keen.
12. Apart from the files named in this spec's tasks, no existing test is changed, and route names and paths, MCP tool names, config keys, events and publish tags are unchanged.
13. `composer test` passes (PHPStan, Pint, type coverage 100%, Pest).

## Design

**Composer.** Edit `composer.json` as criterion 1. Install only through the gitignored `composer.local.json` already in the worktree (path repositories to the three v3 worktrees): `COMPOSER=composer.local.json composer update`. Never run `composer local:install`/`local:update`; never commit `composer.local.json`.

**Provider.**

```php
public function boot(): void
{
    ImpexAbilities::define($this->app->make(Abilities::class));

    Keen::authorizeHistory('impex', function (?Authenticatable $user, Model|string|null $subject): bool {
        $authorizer = Authorizer::for($this->package());
        // same body as 2.x
    });

    $this->registerPolicies();
    $this->registerNotFoundResponses();
    $this->registerMcpServer();
    // publishes and commands unchanged
}
```

`Keen` is `RefactorCircus\Keen\Facades\Keen`. The rule must be registered before the route serves (Keystone UPGRADE step 4); `boot()` is enough.

**MCP server.** Drop the `History` group and the import; update the `TOOLS` docblock (Cortex offers these tools; Keen adds the history tool).

**Tests.** `TestCase::getPackageProviders()` adds `KeenServiceProvider` after `ImpexServiceProvider`; `defineDatabaseMigrations()` loads Keen's migrations from its install path (as Cortex's `TestCase` does). `CortexTestCase` keeps `AiServiceProvider` + `CortexServiceProvider`; if Cortex counts other packages' servers (Keen's), set `keen.cortex.enabled` false there. `NoHistoryUiTest`'s comment points at Keen. Query-count tests keep their counts (see Risks).

**Workbench.** Keen is auto-discovered by Testbench's workbench as a required package; add Keen's migrations to `testbench.yaml` `migrations` next to Cortex's, so `composer build` migrates.

**Docs.** CHANGELOG/UPGRADE per criterion 10; drop the README "Cortex" section's `registerCortex`-era claims ("Optional: Cortex is not a dependency…") for "Cortex 3 offers Impex to its agents when installed; `impex.cortex.*` controls it".

## Out of scope

- Any change to Keen, Cortex or Keystone (missing pieces block this spec).
- Behaviour changes beyond the removals: no new routes, tools, config keys or events.
- Showroom's copy of Impex's schema types (Showroom's own v3 job).
- Tagging or releasing.

## Risks and open questions

- **Unreleased dependencies.** Keystone, Keen and Cortex 3.0 are in open PRs. This PR must not merge before they are tagged `v3.0.0`, or `^3.0` does not resolve.
- **Keen in every test.** Keen records every Impex action event in tests. A query-count test (PerformanceTest, the detection query-count test) that grows turns `impex.audit.enabled` off for its case; it must not raise the count. Any MCP test that compares the full tool list gets Keen's history tool; filter by `ImpexServer::TOOLS`.
- **New hard dependency for applications.** Applications installing Impex 3 get Keen and must run its migrations; Keen records Impex's changes by default (`impex.audit.enabled`). UPGRADE.md says so.
- **404 texts change** on `/impex/history` (Keen's), so the OpenAPI document and client change; documented under Changed.
- No open questions for the user.

## Addendum 2026-12-09: cross-package decisions (D-001, D-002)

- D-001: tests load Keen in the base `TestCase` (provider and migrations) and turn `impex.audit.enabled` off where query counts matter; `src/` adds no runtime guard for Keen (`app()->bound()`, `NullAuditTrail`). Criterion 7 and the Keen-in-every-test risk stand as written.
- D-002: Impex's own history permission `impex.audit.view` stays, registered with `Keen::authorizeHistory('impex', …)`. Criterion 2 stands as written.
