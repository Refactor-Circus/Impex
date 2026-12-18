# References

- **Almanac** `Almanac--2026-12-18-1321-…/tests/Feature/Ingest/IndexDocumentFlowTest.php` — the workaround (start on the queue, not `Flows::run`) and the symptom. Borrow: the scenario of a run parked on a signal with a timeout, then `Flows::travelTo()`.
- **Impex** `src/Domains/Run/Services/Engine.php` (`driveToCompletion`, `executeStep`), `src/Domains/Signal/Services/Waits.php` (`fire`, only resolves `pending` rows), `src/Domains/Run/Support/Context.php` (`awaitSignal`, `sleepUntil`).
- **Impex tests** `tests/Feature/SignalTest.php`, `tests/Feature/TimerTest.php`, `tests/Feature/AuditedFeaturesTest.php` ("returns a parked run…") — fixtures `SignalFlow`, `TimeoutSignalFlow`, `SleepingFlow`.
- **Keen 4** `Keen--2026-12-18-1750-…/UPGRADE.md` and `src/Keen.php` (`historyRoutes`, `historyTools`, `servesHistory`). Borrow: the config block and `createContext()` shape verbatim.
- **Ringside** `vendor/refactor-circus/ringside/src/Worktree.php::setup()` — `auto` copies `composer.local.json`/`.lock` from the package root into a worktree that has none.
- **Impex v3 move** `docs/agent/specs/2026-12-09-2222-…` — precedent for linking unreleased siblings through a gitignored `composer.local.json`.
