# Parked flows in sync runs, Keen 4 — Shaping Notes

Shaped from the owner's brief (an agent job; no live questions). Choices marked "decided during build, pending owner review". The owner needs no backwards compatibility.

## Scope

1. **Bug: `runSync` / `Flows::run` mishandles parked flows.** Found by the Almanac v0.1 build (`Almanac--2026-12-18-1321-…`, `tests/Feature/Ingest/IndexDocumentFlowTest.php`: "Impex's runSync drives a parked signal step as if it were an action, so a run waiting on `parsed` could never time out"). `Engine::driveToCompletion()` executes every `pending`/`running` forward step, including the `signal` and `timer` rows a parked run is waiting on. `executeStep()` claims such a row and resolves its name (`approval`, `sleep`) from the container as an action class, which throws; the row is recorded `failed` with a spurious attempt and error. The run still reads `waiting`, but `Waits::fire()` only resolves a `pending` row, so the signal timeout never fires and a `sleepUntil()` never wakes. A synchronous run must return its parked state cleanly and resume correctly when the signal arrives or the timer fires, with no lost or duplicated steps.
2. **Keen 4.** Keen 4 stops injecting history: Impex sets `impex.keen.history.routes` / `.mcp` (strict booleans, default `true`), calls `Keen::historyRoutes('impex')` inside its own API route group and spreads `Keen::historyTools('impex')` into `ImpexServer`'s tools in `createContext()`. Replace any `redact()` with `redactFor()` (Impex has none). Fix tests that relied on injection. Require `refactor-circus/keen` `^4.0`.
3. **`Http::preventStrayRequests()`** in the test base, so no test reaches the network.
4. **Install.** Impex could not install in throwaway worktrees: a private dependency had no repository listed. Find which, fix it so a clean install works, link Keen 4 (and the Keystone worktree it is built against) locally through gitignored overrides, and bump the worktree's lock.

## Decisions

- **D-1 (decided during build, pending owner review)** Steps a drive executes are action and rollback steps only. `StepType::isExecutable()` names them; `Engine::executeStep()` refuses any other type (signal, timer, child, batch, fan-out, side effect) and `driveToCompletion()` only pushes executable steps, returning as soon as none is left. Guarding `executeStep()` too also protects `Flows::redeliverSteps()`, which redelivers every recorded step.
- **D-2 (decided during build, pending owner review)** History flags default `true` (Keen's UPGRADE: on for signed-in/staff surfaces; the Impex API sits behind `auth:api`), departing from the configuration standard's "opt-in flags default false". Coerced with `filter_var(..., FILTER_VALIDATE_BOOLEAN)` from `IMPEX_KEEN_HISTORY_ROUTES` / `IMPEX_KEEN_HISTORY_MCP`.
- **D-3 (decided during build, pending owner review)** The history route is registered by `ImpexServiceProvider::boot()` through `loadApiRoutesFrom(fn () => Keen::historyRoutes('impex'))`: history is package-wide, not one domain's.
- **D-4 (decided during build, pending owner review)** The missing repository was **`refactor-circus/keen`**, in the main checkout's stale, gitignored `composer.local.json` (generated before Keen joined `composer.json`'s repositories, still requiring `atrium`/`pennantplus` `dev-main`). Ringside's `auto` worktree setup copies that file and its lock into every new worktree, so Atrium, Cortex and PennantPlus asked for `refactor-circus/keen` and nothing listed it. The committed `composer.json` lists every private package it needs; a plain clean install of it resolves. Fixes on the branch: `bin/composer-local.php` writes `minimum-stability: dev` (with `prefer-stable`) so sibling `dev-main` path links resolve at all (`composer local:update` failed on the canonical path repositories otherwise), and `ring-master.yml` sets `build.worktree.setup: composer local:update`, so a worktree regenerates its local manifest from the branch's `composer.json` instead of copying the stale one. The main checkout's stale files are left alone (read-only for this job); regenerate them with `composer local:update`.
- **D-5 (decided during build, pending owner review)** This worktree links Keen 4 and Keystone through a hand-written, gitignored `composer.local.json` (path repositories to their job worktrees, Keen at `4.0.x-dev as 3.99.0` so Cortex 3.2's `refactor-circus/keen ^3.0` accepts it), as the v3 move did. Installed with `COMPOSER=composer.local.json composer update`. The two path repositories mirror (`symlink: false`) rather than link: Scramble's export through a symlinked Keystone loses the resource schemas, so `openapi.json` would read as stale (the v3 move regenerated it from a vendor install for the same reason).
- **D-6 (decided during build, pending owner review)** No Impex version is picked: the Keen 4 move is filed under `Unreleased` → `### Breaking` in the CHANGELOG with an "Upgrading to Keen 4" section in UPGRADE.md, and the branch alias stays `3.0.x-dev`. Requiring a new Keen major is breaking for consumers, so the owner may want to tag it 4.0.0.
- **D-7 (decided during build, pending owner review)** Cortex 3 (3.2 / main) offers a package's `TOOLS` plus Keystone `McpHooks` tools only; Keen 4 no longer hooks the history tool, so Cortex agents lose `impex__list-impex-history-tool`. `tests/Cortex/CortexTest.php` now pins that absence (it will fail, and should be flipped, once Cortex reads a server's context). Fixing it is Cortex's work, not Impex's.
- **D-8 (decided during build, pending owner review)** `openapi.json` and `client/` need no change: the history route keeps its path, name and responses, and a fresh export matches.

## Context

- Almanac follow-up line: `docs/agent/specs/2026-12-18-1321-…/spec.md` "Follow-ups → Impex".
- Keen 4 contract: `Keen--2026-12-18-1750-history-is-opt-in-per-package/UPGRADE.md` "Upgrading to 4.0".
- No UI surface; `openapi.json` and `client/` are regenerated because `/history` stays in the API.

## Standards

- `architecture/configuration` — the new `keen.history` flags (banner, env, coercion; D-2 departs on the default).
- `architecture/service-providers` — optional surfaces gated by a strict `=== true` flag (Keen's `servesHistory()` does the check).
- `architecture/dependencies` — Keen is a required sibling, switched by config.
- `testing/test-layers` — engine behaviour tested through `Impex::runSync()` / `Flows`; surface tests for route and tool wiring.
