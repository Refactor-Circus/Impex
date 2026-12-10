# Decisions

## D-001: How do tests run with Keen installed?
- Choice: The base `tests/TestCase.php` loads `KeenServiceProvider` and Keen's migrations, and turns auditing off (`impex.audit.enabled` false) in the cases where query counts matter. No runtime guards in `src/` (no `app()->bound()` checks, no `NullAuditTrail` binding).
- Rationale: user decision for every v3 migration; matches the spec's Design and criterion 7.
- Date: 2026-12-09
- Raised by: spec review (cross-package consistency)

## D-002: Does Impex keep its own history permission?
- Choice: Yes. Impex keeps `impex.audit.view` for the whole history (`view`/`viewAny` on the record for one record's history), registered with `Keen::authorizeHistory('impex', …)` in the provider's `boot()`.
- Rationale: user decision: every package has its own history permission registered with Keen; matches criterion 2.
- Date: 2026-12-09
- Raised by: spec review (cross-package consistency)

## D-003: OutputSchemaTest's fixed tool count (37) breaks when ListImpexHistoryTool goes; how to fix it?
- Choice: Replace the fixed count with `->not->toBeEmpty()`; the real assertion (no structured tool without an output schema) stays. The file joins group 1's file list.
- Rationale: user asked for the root fix: a magic count breaks on every tool change; the history tool is still served, by Keen through McpHooks, so only the declared `TOOLS` shrink.
- Date: 2026-12-09
- Raised by: build (group 1)

## D-004: Cortex 3 now namespaces pulled package tools as `{key}__{tool}` (Cortex D-014); what changes here?
- Choice: Cortex tests and docs use the namespaced names; the package's own tool names are unchanged.
- Rationale: user chose namespacing in Cortex to end 8 cross-package name collisions
- Date: 2026-12-09
- Raised by: Cortex rework (D-014)
