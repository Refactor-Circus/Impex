# Impex

This repository is a Laravel package. Keep the package focused, idiomatic, and easy for Laravel developers to install, test, and maintain.

## Package Conventions

- Use Laravel-native package APIs and the existing service provider shape before adding abstractions.
- Keep package names, namespaces, Composer metadata, publish tags, documentation, and examples aligned with `refactor-circus/impex`.
- Add only the files and dependencies needed for the package behavior being implemented.
- Prefer explicit Laravel package code over helper abstractions unless the extension point is real.
- Keep tests focused on observable package behavior through public APIs, service provider wiring, commands, routes, published resources, and documentation promises.

## Layout

The package follows the mono domain-module layout (see `/Users/jay/Herd/mono/agent-os/standards/architecture/domain-modules.md`). Code lives in `src/Domains/{Run,Flow,Signal,Batch,Channel,Message,Subscription,Artifact}` (namespace `RefactorCircus\Impex\Domains\{Domain}`), each with its own `{Domain}ServiceProvider` registered by `Domains\DomainServiceProvider`; the domain providers extend `RefactorCircus\Keystone\Support\ServiceProvider`, whose `loadApiRoutesFrom()` loads their routes into the shared `impex.` API group (the inbound channel routes keep their own middleware group in `MessageServiceProvider`). Models are named `{Entity}Model` and keep their old class names as morph aliases. The engine and its collaborators live in `Domains\Run\Services`; the flow base classes and DSL builders in `Domains\Flow\Support`; the dashboard read endpoints (`impex/stats`, `impex/search`, `impex/settings-summary`, with their `RunStats` and `SettingsSummary` value objects) in `Domains\Run`. Package-wide pieces (`Impex`, the facade, `ImpexException`, `Mcp\ImpexServer`, `Support\`, `Testing\Flows`, `impex:prune`) stay at the top level. The queued jobs stay in `src/Jobs` because their class names are inside queued payloads. `config/impex.php` stays one file.

Impex is a JSON API plus an MCP server, with no PHP UI: no views, no translations, no Blade and no Atrium PHP. Nothing under `src/`, `config/`, `database/` or the workbench's PHP may name Atrium (`tests/Feature/AtriumRemovedTest.php`), `tests/ArchTest.php` checks that `RefactorCircus\Impex` does not use `RefactorCircus\Atrium`, and Atrium is never a Composer dependency or suggestion. Impex ships its Atrium front-end module, JavaScript only: the Vue sources in `atrium/` (`@refactor-circus/impex-atrium`, built with Atrium's `@refactor-circus/atrium/vite` preset and typed by `client/src/schema.d.ts`) build into the committed `dist/atrium/` (`atrium.js`, `chunks/`, `atrium.css`, `build.json`), which `composer.json` declares under `extra.atrium`; Atrium v2 discovers it and injects it into its page. What Impex adds to Atrium (feature, nav, widgets, settings panel, search source, screens and the `impex.run-link` hook) is a static JSON manifest, `atrium/src/integration.json`, never PHP: the build validates it and writes `dist/atrium/integration.json`, which `extra.atrium.integration` names. To change it, edit `atrium/src/integration.json` and rebuild; `atrium/test/integration.test.ts` checks every key it names is registered in `atrium/src/atrium.ts`. The module's components compose Nuxt UI and the SDK's `Atrium*` components (no raw `<button>`, `<input>`, `<select>`, `<textarea>`, `<table>`, `<details>` or `<a href>`); `atrium/test/nuxt-ui-guard.test.ts` enforces it. After changing anything in `atrium/` (or the client it imports), run `pnpm -C atrium install && pnpm -C atrium typecheck && pnpm -C atrium test && pnpm -C atrium build` and commit `dist/atrium/`; `tests/Feature/AtriumModuleTest.php` fails on a stale build and the CI `ui` job rebuilds and diffs it. `/atrium` is export-ignored, `/dist` ships. The API is described by `openapi.json` at the package root, exported by `dedoc/scramble` from the Testbench workbench (its config and `workbench/app/OpenApi/ResourceResponses.php` live in `workbench/`; nothing in `src/` or `config/` references `Dedoc\Scramble`), and `client/` is the `@refactor-circus/impex-client` TypeScript package generated from it. Both are generated: after changing a route, a request, a Data or a resource, run `composer client:generate` and commit `openapi.json` and `client/`. `tests/Feature/OpenApiTest.php` fails on a stale export or checksum.

## Keystone

Impex stands on `refactor-circus/keystone`, the suite's shared runtime. Use its classes rather than adding local copies:

- `ImpexServiceProvider` extends `RefactorCircus\Keystone\Support\PackageServiceProvider`: `definition()` describes the package (`impex`, `RefactorCircus\Impex`, `ImpexServer`, Gate authorization by default), `registerPackage()` runs right after `mergeConfigFrom()` and before the domain providers, and `boot()` defines `ImpexAbilities`, registers the history rule with `Keen::authorizeHistory('impex', …)` and the history route with `loadApiRoutesFrom(fn () => Keen::historyRoutes('impex'))`, and uses `registerPolicies()`, `registerNotFoundResponses()` (a missing record on an `impex.` route answers a plain `Not found.`) and `registerMcpServer()`.
- Impex requires `refactor-circus/keen` `^4.0` (always installed) and has no audit code of its own. Keen records Impex's changes and Keen serves Impex's history where Impex opts in: `GET impex/history` (`impex.history.index`, behind `impex.routes.middleware`), registered with `Keen::historyRoutes('impex')` while `impex.keen.history.routes` is `true`, and `list-impex-history-tool`, which `ImpexServer::createContext()` adds from `Keen::historyTools('impex')` while `impex.keen.history.mcp` is `true` (it is not in `ImpexServer::TOOLS`, so Cortex 3 does not offer it). Impex only decides who may read it (`impex.audit.view` for the whole history, `view`/`viewAny` on the record for one record's). With `impex.audit.enabled` off, Keen records nothing of Impex's, the route answers 404 and the tool is not offered. Audit contracts (`Auditable`) come from `RefactorCircus\Keen\Audit\Contracts`. Never add audit tables, writers, history routes, history tools or audit APIs to Impex.
- Cortex offers Impex to its agents on its own: Cortex 3 reads Impex's server and tools from Keystone's `PackageRegistry` and the `impex.cortex` config. Impex never names a Cortex class (`tests/ArchTest.php`); `refactor-circus/cortex` is a development dependency only, for `tests/Cortex/CortexTest.php`. Cortex registers each tool for agents as `impex__{tool}` (`impex__list-runs-tool`); Impex's own tool names, `impex.cortex.tools` and published description overrides stay bare.
- Action input is a `final readonly` `{Action}Data` in the domain's `Data/` (on `RefactorCircus\Keystone\Data\Data`), never an array: fields are promoted constructor properties (camelCase of the input keys; enums for enum values; `T|Missing = new Missing` for partial updates), `rules()` lives on the Data, and the starting events that took input carry the Data. Lists expose `pagination()` (`Pagination::cursor(default: 25, max: 200)`) and add its `rules()`; their tools add its `schema()`. HTTP and MCP requests validate once: their `rules()` return the identifier rules plus `XData::rules()` (identifiers first, so they win), and `persist()`/`handle()` build with `XData::fromValidated($this->validated() / $validated)` - never `XData::from()` in a request (ArchTest). Code that vouches for its values uses `new XData(...)`. The subscriber feed (`ListSubscriptionEventsData`) keeps its documented `after`/`limit` instead of Keystone's pagination. Flow authoring and running (`Flow`, the DSL builders, `FlowArguments`, `Impex::run()`, `Engine`, `BatchRunner`) are not Actions and take no Data.
- API resources extend `RefactorCircus\Keystone\Http\Resources\JsonResource` and declare `schema(JsonSchema $schema)` next to `toArray()` (always-present fields `required()`, conditional ones not, `nullable()`, enum values listed; nullable enums include `null`). MCP requests answer with `(new XResource($m))->additional([...])->toStructuredResponse()` / `XResource::collection($page)->toStructuredResponse()`, and each tool declares `outputSchema()` as `XResource::structuredSchema($schema)` / `collectionSchema($schema, ListXData::pagination())` plus its extra keys, or a hand-written schema for a plain array. `mcpTool()` in tests is Keystone's `Testing\McpTools::call()`, which checks every structured answer against the tool's schema; `tests/Feature/Mcp/OutputSchemaTest.php` requires the declaration. `tests/ArchTest.php` uses Keystone's `Testing\Arch` (actions take Data, Data has rules, every action dispatches a starting and a finished event and does its writes inside `DB::transaction()`, every model fires an event for every Eloquent hook, requests never call `Data::from(`), and `parityGaps()` uses `Testing\Parity`. An Action with an HTTP route and no MCP tool must be listed in `MCP_EXCEPTIONS` (`tests/Pest.php`) with its reason, as `ShowRunStatsAction`, `SearchRunsAction` and `ShowSettingsSummaryAction` are (dashboard aggregates; agents use `list-runs-tool`).
- Events implement `RefactorCircus\Keystone\Contracts\{ActionStartingEvent,ActionFinishedEvent,ModelLifecycleEvent}`; models use `RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents`.
- Tables: models resolve their table with `getTable()` from `Support\Tables` (`impex.tables`, a `RefactorCircus\Keystone\Database\Tables`); migrations, `Rule::unique`/`exists` (by model class), and every raw query builder call in the engine (claims, leases, fan-out, delivery, pruning) use the same keys, never literal `impex_*` names. `tests/ArchTest.php` rejects a literal with Keystone's `Arch::literalTableNames()`, and `tests/Modes/RenamedTables` re-runs a full flow run and a subscription delivery against renamed tables.
- HTTP requests extend `RefactorCircus\Keystone\Http\Requests\Request` (a guest gets `401`, a signed-in user without the ability `403`; the subscriber API's `SubscriptionRequest` keeps `403` for a refused subscriber, who is authenticated by its credentials, not as a user), MCP requests `RefactorCircus\Keystone\Mcp\Requests\Request`, tools `RefactorCircus\Keystone\Mcp\Tool`; `ImpexServer` extends `RefactorCircus\Keystone\Mcp\Server` and declares Impex's own tools in `TOOLS` (no history tool; tests compare against `ImpexServer::TOOLS`).
- Outside a request, get the authorizer with `Authorizer::for(app(PackageRegistry::class)->get('impex'))`.
- `ImpexException` extends `RefactorCircus\Keystone\Exceptions\PackageException`, so every Impex exception answers `409` with its message over HTTP and returns its message over MCP.
- `Support\Policies\Policy` extends `RefactorCircus\Keystone\Policies\Policy`; use `allowsOnParent()` for a child model and `allowsOnRun()` for a model that may have no run. Every model has a policy, registered from `impex.policies` by `registerPolicies()`; `tests/ArchTest.php` checks with `Arch::modelsWithoutPolicies()`.
- `Domains\Flow\Support\ResumableAction` is Impex's own flow primitive, not a Keystone action.

## Quick Commands

- Full validation: `composer test`
- Formatting check: `composer lint:check`
- Static analysis: `composer analyse`
- Pest tests: `composer test:unit`
- Workbench build: `composer build`
- Workbench server: `composer serve`
- Regenerate `openapi.json` and the TypeScript client: `composer client:generate` (needs Node; commit `openapi.json` and `client/`)
- Export `openapi.json` alone: `composer openapi:generate`
- Type-check the client: `npm --prefix client run typecheck`
- Atrium module (pnpm 10.18): `pnpm -C atrium install`, then `pnpm -C atrium typecheck`, `pnpm -C atrium test`, `pnpm -C atrium build` (commit `dist/atrium/`)

## Local Skills

- `package-scaffold`: use when adding package capabilities or wiring them through the service provider, including commands, migrations, routes, config, views, translations, assets, middleware, publish tags, workbench files, and console-only behavior.
- `package-testing`: use when adding or changing package tests with Pest 5 and Orchestra Testbench.
- `package-release`: use when preparing changelog, release notes, tags, or GitHub release workflow changes.
- `package-compatibility`: use when reviewing code, dependencies, or CI against the PHP and Laravel support matrix.
- `package-generate-skill`: use when updating the bundled Boost skill from the package implementation, README, and examples.

## Engine Invariants

These are load-bearing. Changing any of them changes correctness, not style.

- `handle()` is replayed from the top on every drive. Steps are keyed by their
  position in the replay, so the DSL call order must be deterministic. Anything
  unrecomputable goes through `sideEffect()`.
- A step is **claimed before it executes**. A unique `(run_id, phase, sequence)`
  alone does not make at-least-once delivery safe, because a record-after-execute
  step calls the upstream before it can lose an insert race.
- A lapsed lease is reclaimable **by design** — that is what stops a killed
  invocation wedging a run. The guarantee is at-most-once per lease, not
  exactly-once. Say so in docs rather than implying otherwise.
- `lease_seconds` must stay above `max_step_seconds`, or a legitimately slow
  step is reclaimed while still working and runs twice.
- Jobs carry identifiers only, never payloads. There is an arch test for this.
- `DriveRun`, `DetectStream` and `DeliverSubscription` are
  `ShouldBeUniqueUntilProcessing`. The bus does not take a unique job's lock
  (only the `dispatch()` helper does), so `JobRouter` and `SubscriptionJobs`
  take `UniqueLock` themselves before dispatching, and each job's `uniqueFor`
  is set so a lost job cannot hold its place for good.
- An append stream is fanned out by detection shard 0 alone, in id order;
  snapshot detection is what `detection.concurrency` parallelises.
- `DriveRun`, `DetectStream` and `DeliverSubscription` are
  `ShouldBeUniqueUntilProcessing`. The bus does not take a unique job's lock
  (only the `dispatch()` helper does), so `JobRouter` and `SubscriptionJobs`
  take `UniqueLock` themselves before dispatching, and each job's `uniqueFor`
  is set so a lost job cannot hold its place for good.
- An append stream is fanned out by detection shard 0 alone, in id order;
  snapshot detection is what `detection.concurrency` parallelises.
  Every job uses `Support\Concerns\UsesConfiguredMiddleware`, so applications
  add queue middleware per job class through `impex.jobs.middleware`; a new job
  uses it too.
- Anything leased — steps, batch items, touched subjects — is reclaimed by
  `impex:tick` once its lease lapses, and counts the dead attempt. A job may
  release early on a timeout (`Interruptible`, `SIGALRM`), never on `SIGTERM`,
  which lets the work finish.
  Anything above the inline threshold goes to the artifact disk.
- Waits longer than the queue's delay ceiling are timer rows, never delayed
  jobs. `impex:tick` is required, not optional.
- Timer and lease claims use a lease predicate, never a bare `claimed_at IS NULL`
  — that strands the row forever if the claimer dies mid-dispatch.
- Artifacts use `Prunable`, not `MassPrunable`: mass pruning never fires
  `pruning()` and would orphan every stored object.
- Artifact retention must never be shorter than the retention of the rows
  pointing at artifacts.
- A rollback is captured when the forward step is recorded, so unwinding never
  replays the flow. That is why `undoWith()` takes a class, not a closure.
- The vocabulary is deliberately plain: unit, rollback, undo. Do not reintroduce
  saga jargon.
- Replay is O(history) per drive. Per-item fan-out is capped; large collections
  use `batch()`, whose per-item state lives outside the replay log.
- Engine collaborators are resolved from the container, not newed up. Adding
  behaviour means a new collaborator or a decorated contract, not another method
  on Engine.
- Impex is the application's one way in and out. Anything a package sends —
  webhooks, API calls, feeds, mail, subscriber pushes — goes through a channel
  and its transport so it lands in the ledger. Domain packages add a `Stream`;
  the generic machinery (channels, transports, subscriptions, delivery) lives
  here.
- The ledger write is the hot path: one query-builder insert, no per-row model
  events. Keep it that way. An outbound message adds one plain update per
  attempt, on the same row.
- An outbound message is recorded before it is sent, and its run is created in
  the same transaction; jobs are queued after the commit. `Impex::send()` never
  sends itself, and a `Receipt` never says more than "accepted". The one
  synchronous path is `ChannelSender::send()`, for the subscription Dispatcher,
  which is already on a queue and must keep its batches in order.
- Transports send and return a `TransportResult`. They never record, and never
  decide about retries beyond saying a failure is not retryable.
- A message with a `builder` holds a reference only; its payload is built inside
  each attempt and never stored, by a retry or a replay either.
- `Impex::report()` is how a channel flow that sends with its own action says
  what came of it. A message that got across stays sent.
- `messages.run_id` is the run that caused a message, `started_run_id` the run it
  started. Never mix them: the loop guard walks the two.
- An outbound body is kept until its run is over, whatever the body policy;
  `MessageSettler` applies the policy then.
- A pending step is only ever run by an `ExecuteStep` job or a `step_retry`
  timer. A drive waits on it and does not queue it, so whatever puts a step back
  to pending must queue it too.
- Subscriptions scale with changes, never with catalogue size times
  subscribers: nothing per subscriber on the write path, filters matched as
  rules (a stream's `SubscriptionMatcher`) and never expanded into rows,
  fan-out one narrow `(subscription_id, event_id)` row per match, payloads
  built at send time. Every stage works in chunks with a constant number of
  queries; there is a query-count test for detection.
- A stream's `topics()` order is stored as bits. Append topics; never reorder
  or remove one.
- A subscription's cursor moves only on a 2xx, and one delivery runs per
  subscription at a time, so a subscriber sees batches in order.
- Table names come from `impex.tables`, never literals: see Tables above.

## Workflow

- Specs, product docs and this package's standards live in `docs/agent/`; read the matching standards before changing code.
- Done means `composer test` passes. When work must break a standard, add a row to `docs/agent/standards-feedback.md`.
- Keep this checkout on `main`: other packages build against it. Never switch branches, commit or stash here; make every change in a worktree beside the package: `git worktree add ../<Package>--<slug> -b <branch> origin/main`, removed once it is merged.
