# Upgrade Guide

## Upgrading to 4.0 from 3.x

Impex 4.0 requires `refactor-circus/keystone` `^4.0` and `refactor-circus/keen` `^4.0`. Upgrade them together: `composer require refactor-circus/impex:^4.0 refactor-circus/keen:^4.0 refactor-circus/keystone:^4.0` (and `refactor-circus/cortex:^4.0` if you use Cortex).

1. **Nothing to register.** Impex opts in to its own history: `GET impex/history` (`impex.history.index`) and `list-impex-history-tool` keep their names, now served behind `impex.keen.history.routes` and `impex.keen.history.mcp`, both `true` by default (`IMPEX_KEEN_HISTORY_ROUTES`, `IMPEX_KEEN_HISTORY_MCP`). Only the boolean `true` serves. Remove `routes`, `mcp` and `except` from a published `config/keen.php`; `keen.history.enabled` still switches every package's history off.
2. **Published config.** Add the `keen` section to a published `config/impex.php`, or republish it (`php artisan vendor:publish --tag=impex-config --force`). Without the section, nothing is served.
3. **Signed-in readers only.** Keen 4 refuses every guest read, whatever `impex.authorization.enabled` says, and a plain signed-in user reading one record's history needs `view` on it, `impex.audit.view`, Keen's `viewAuditLog` ability or `keen.entries.view`.
4. **Cortex agents.** Cortex 4 reads the tools Impex's server context really serves, so agents see `impex__list-impex-history-tool` while `impex.keen.history.mcp` is on.
5. **Re-run `php artisan route:cache`.**


## Upgrading to 3.0 from 2.x

Impex 3.0 builds on Keystone 3.0, Keen 3.0 and Cortex 3.0. Keystone keeps only generic helpers; Keen owns auditing and serves every package's history; Cortex offers every suite package to its agents on its own. Impex's history keeps its route, name, tool name and rule, now served by Keen, and nothing else in Impex's API changes.

### Applications

1. **Upgrade the suite in lockstep.** Impex 3.0 requires `refactor-circus/keystone` `^3.0` and `refactor-circus/keen` `^3.0`, so every suite package you use needs its release on Keystone 3 first. Upgrade them together: `composer require refactor-circus/impex:^3.0 refactor-circus/keen:^3.0 refactor-circus/keystone:^3.0` (and `refactor-circus/cortex:^3.0` if you use Cortex).
2. **Run Keen's migrations.** Keen is now a dependency, always installed with Impex, and records Impex's changes by default (`impex.audit.enabled`, `IMPEX_AUDIT_ENABLED`). Run `php artisan migrate` (Keen loads its own migrations; publish them with `php artisan vendor:publish --tag=keen-migrations` if you keep migrations in the application) before Impex's first action. If Keen was already installed under 2.x, its tables are there and Impex's existing history is kept. To keep Impex out of the audit log, set `impex.audit.enabled` to `false`.
3. **The history route and tool keep their names.** `GET impex/history` is still `impex.history.index`, behind `impex.routes.middleware`, and the MCP tool is still `list-impex-history-tool`; Keen serves both now. The rule is unchanged: a guest is refused, the whole history needs `impex.audit.view`, one record's history needs `view` on the record (`viewAny` on its class once it is deleted). Its `404` texts are Keen's: `Auditing is turned off for this package.` while `impex.audit.enabled` is off, `No audit log is available.` when reading the audit log is switched off. A client that matched the 2.x text (`No audit log is installed. ...`) matches the status instead. Re-run `php artisan route:cache` after upgrading. Keen's own `keen.history` config (`enabled`, `routes`, `mcp`, `except`) can serve less; see Keen's upgrade guide.
4. **References to `ListImpexHistoryTool` go.** `RefactorCircus\Impex\Mcp\Tools\ListImpexHistoryTool` is deleted and `ImpexServer::TOOLS` lists 37 tools (it listed 38). Keen adds `list-impex-history-tool` to Impex's server while Impex audits, so MCP clients need no change. Drop any import of the class, and compare tool lists in your tests against `ImpexServer::TOOLS`, without `Server::withoutHistory(ImpexServer::TOOLS)`, which Keystone 3 no longer has.
5. **`MessageReplayedActionEvent` is a Keen `Auditable`.** A listener or test that checked it against `RefactorCircus\Keystone\Audit\Contracts\Auditable` uses `RefactorCircus\Keen\Audit\Contracts\Auditable` instead. The other Keystone audit classes moved to Keen the same way; see Keen's upgrade guide.
6. **Cortex needs no setup.** Cortex 3 offers Impex to its agents on its own: its server, instructions, tool descriptions and tools, read from the `impex.cortex` config (`enabled`, `server`, `tools`, unchanged). Nothing is registered in your app, and Cortex is no longer suggested by Impex. Code that asked `CortexIntegration::for(...)` about Impex asks `Cortex::packages()->for('impex')` (same `active()`, `tools()`, `instructions()`, `description()`). Cortex 3 offers each tool to agents as `impex__{tool}` (`impex__list-runs-tool`): use that name in Cortex agent tool lists. `impex.cortex.tools`, published description overrides and Impex's MCP server keep the bare names. To keep Impex out of Cortex, set `impex.cortex.enabled` to `false` (`IMPEX_CORTEX_ENABLED=false`).

### Published config

A published `config/impex.php` needs no change: the `audit` and `cortex` sections keep their keys, env variables and defaults, and `impex.routes.middleware` still defaults to `['api', 'auth:api']`. Only the banners above those two sections were reworded; republish (`php artisan vendor:publish --tag=impex-config --force`) to get them.

### Stored data

No data upgrade. Impex's tables are unchanged, and Keen reads the audit entries Impex wrote under 2.x unchanged.
