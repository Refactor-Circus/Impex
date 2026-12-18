# Parked flows in sync runs, Keen 4

## Goal
A flow run synchronously (`Impex::runSync()`, `Flows::run()`) that parks on a signal or a timer comes back parked and resumes exactly once when the signal arrives or the timer fires. Impex moves to Keen 4's opt-in history, and its tests can never reach the network.

## Acceptance criteria
1. `runSync()` of a flow that parks on a signal returns the run `waiting`, with the signal step still `pending`, zero attempts and no error, and returns at once rather than spinning to its budget.
2. A signal delivered to that run completes it; every action before the wait ran exactly once and nothing ran twice.
3. `runSync()` of a flow whose signal wait has a timeout returns it `waiting`; once the timeout passes (`Flows::travelTo()`), the timer closes the wait (`skipped`) and the run completes with the default.
4. `runSync()` of a flow that sleeps returns it `waiting` with the timer step `pending`; once the timer is due the run completes and the work after the sleep runs exactly once.
5. `Engine::executeStep()` executes only action and rollback steps: redelivering a parked signal or timer step (as `Flows::redeliverSteps()` does) leaves it `pending` with no attempt recorded.
6. `config('impex.keen.history.routes')` and `config('impex.keen.history.mcp')` exist, are booleans coerced from `IMPEX_KEEN_HISTORY_ROUTES` / `IMPEX_KEEN_HISTORY_MCP`, and default to `true`.
7. With `impex.keen.history.routes` on, `GET /impex/history` (`impex.history.index`) is served inside Impex's API group behind `impex.routes.middleware`, registered by Impex with `Keen::historyRoutes('impex')`; with it off at boot, no such route exists.
8. With `impex.keen.history.mcp` on and Impex auditing, `ImpexServer`'s tool search offers `list-impex-history-tool`, added by `Keen::historyTools('impex')` in `createContext()`; with the flag off, or `impex.audit.enabled` off, it does not; building the context twice adds it once.
9. Impex requires `refactor-circus/keen` `^4.0` and calls no removed Keen 3 API (`redact()`).
10. The test base calls `Http::preventStrayRequests()`, so an unfaked outbound HTTP call fails the test.
11. `composer.json` lists a repository for every private package a clean install resolves; `bin/composer-local.php` writes a manifest whose sibling `dev-main` links resolve (`minimum-stability: dev`, `prefer-stable: true`); `ring-master.yml` makes worktree setup regenerate the local manifest (`composer local:update`) rather than copy the main checkout's.
12. `openapi.json` and `client/` match a fresh export; `README.md`, `UPGRADE.md` and `CHANGELOG.md` describe the fix and the Keen 4 flags.

## Design
- `StepType::isExecutable(): bool` — `Action`, `Rollback` true; every other case false.
- `Engine::executeStep()` returns early when the step's type is not executable (before any claim).
- `Engine::driveToCompletion()` selects pending/running steps whose type is executable; when none remain the run is parked (or waiting on a child/batch) and is returned at once.
- `config/impex.php`: `'keen' => ['history' => ['routes' => filter_var(env('IMPEX_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN), 'mcp' => …]]` under the Auditing banner.
- `ImpexServiceProvider::boot()`: `$this->loadApiRoutesFrom(fn () => Keen::historyRoutes('impex'))`.
- `ImpexServer::createContext()`: `$this->tools = [ToolSearch::class => [...self::TOOLS, ...Keen::historyTools('impex')]]; return parent::createContext();`.
- `tests/TestCase.php::setUp()` (and so every suite extending it) calls `Http::preventStrayRequests()`.

## Out of scope
- Running child runs and batches inline in `runSync()` (they still progress through the queue; `runSync()` now just stops pushing instead of failing their rows).
- Changing the main checkout's stale `composer.local.json` (read-only for this job).
- Cortex's own Keen 4 constraint (it still says `^3.0`; linked here through an inline alias).

## Risks and open questions
- `composer.json` at `^4.0` cannot install from VCS until Keen 4.0 is tagged and Cortex accepts it.
