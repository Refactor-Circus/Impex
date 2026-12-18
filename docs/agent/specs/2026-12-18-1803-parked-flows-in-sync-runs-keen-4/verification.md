# Verification: Parked flows in sync runs, Keen 4

Date: 2026-12-18 · Result: PASS

Built against Keen 4 (`Keen--2026-12-18-1750-…`) and Keystone (`Keystone--2026-12-18-1414-…`), mirrored through the gitignored `composer.local.json` (D-5).

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: sync run parked on a signal returns untouched, at once | pass | tests/Feature/SyncRunTest.php "returns a run parked on a signal untouched, without spinning to its budget" (sync and null queues); tests/Feature/AuditedFeaturesTest.php "returns a parked run rather than spinning until the budget expires" |
| Criterion 2: signal resumes it, every step once | pass | tests/Feature/SyncRunTest.php "resumes a sync run once its signal arrives, running every step once" |
| Criterion 3: signal timeout fires after a sync run | pass | tests/Feature/SyncRunTest.php "times out a sync run's signal wait when its timer fires" |
| Criterion 4: sleep wakes after a sync run, rest runs once | pass | tests/Feature/SyncRunTest.php "wakes a sleeping sync run when its timer fires, running the rest once" |
| Criterion 5: executeStep runs only action and rollback steps | pass | tests/Feature/SyncRunTest.php "never executes a parked signal or timer step when steps are redelivered" (signal, timer), "executes only action and rollback steps" |
| Criterion 6: `impex.keen.history.*` flags, coerced, default true | pass | tests/Feature/ConfigPatternTest.php "keeps the audit and cortex sections…", "reads the audit, history and cortex switches from their env names" |
| Criterion 7: history route registered by Impex, absent when off | pass | tests/Feature/HistoryTest.php "serves impex.history.index at /impex/history behind impex.routes.middleware", "registers the history route itself, and none while impex.keen.history.routes is off" (on, off), "the history route with authorization on" block; tests/Feature/PermissionsTest.php history test |
| Criterion 8: history tool from createContext, strict flag, once | pass | tests/Feature/HistoryTest.php "offers Keen's list-impex-history-tool while Impex audits, and not once auditing is off", "offers the history tool only while impex.keen.history.mcp is exactly true" (false, 'true', 1, null), "adds the history tool once however often the context is built" |
| Criterion 9: keen ^4.0, no `redact()` | pass | tests/Feature/ComposerTest.php "requires keen 4 and keystone 3 and no other suite package"; `grep -rn "redact(" src tests config workbench` finds nothing |
| Criterion 10: stray requests prevented | pass | tests/Feature/StrayRequestsTest.php "refuses an outbound call nothing faked", "still answers a faked call"; tests/TestCase.php::setUp() |
| Criterion 11: repositories, local manifest, worktree setup | pass | tests/Feature/ComposerTest.php "lists a repository for every private suite package it installs", "writes a local manifest whose sibling dev-main links resolve", "sets a job worktree up by regenerating its local manifest…"; manual: regenerated manifest resolves the sibling mains (`composer update --dry-run`, keen at ^3.0) |
| Criterion 12: openapi/client fresh, docs | pass | tests/Feature/OpenApiTest.php "it matches a fresh export from the workbench"; tests/Feature/DocsTest.php; CHANGELOG.md Unreleased (Breaking, Fixed), UPGRADE.md "Upgrading to Keen 4", README.md, docs/09, 10, 13, 15 |
| Tasks | pass | every box ticked |
| Full gate | pass | `composer test` exit 0: PHPStan 0 errors, Pint clean, type coverage 100.0 %, Pest 569 passed |
| Standards drift | pass | `vendor/bin/ringside check`: check passed |

## Failures

None.
