# Standards for Impex v3: move to Keystone 3, Keen 3 and Cortex 3

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Keen moves into `require` (Impex uses its `Auditable` and `authorizeHistory()`), Cortex stays dev-only; follows the rewrite in Standards PR #4 (require the siblings you integrate with). The installed copy still says optional integrations stay out of `require`; that rule is superseded for the suite |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | `ListImpexHistoryTool` removal and `TOOLS` change are a breaking major, listed in CHANGELOG and UPGRADE; nothing else in the public surface changes |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | `boot()` drops `registerCortex()`/`loadHistoryRoutes()` and registers the history rule with Keen |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | `audit`/`cortex` sections kept with defaults; banners reworded; `routes.middleware` stays a list |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | The history rule keeps its meaning (guest 401, refused 403, `impex.audit.view`, `view`/`viewAny`) |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | `impex.history.index` keeps its name, path and middleware, now loaded by Keen |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | Source scan for removed Keystone names; no `RefactorCircus\Cortex` use in `src/` |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | History, Cortex and composer behaviour asserted through public seams (HTTP, MCP context, `Keen::allowsHistory()`) |
