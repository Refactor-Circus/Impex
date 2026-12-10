VERDICT: CHANGES

Gate results:
- composer test: FAILED (phpstan passed, pint passed, pest 545/547). Two failures.
  1. tests/Feature/PermissionsTest.php:264 "needs impex.audit.view for the whole history, and view on a record for its own": expected 404 (old "no audit log installed" behaviour) but got 200, because Keen now serves the history. Test is outside the changed files and not in the spec's task list (criterion 12), but it asserts pre-v3 behaviour and must be updated.
  2. tests/Feature/ConfigPatternTest.php:103 "registers the JSON API and the web MCP server...": `$mcp->getLocalServer('impex')` is a Closure, expected null. The local MCP server is registered outside local development; check whether Keen or Cortex registers it, or whether the test environment changed.
- composer lint:check: passed.
- composer exec ringside check: passed.

Acceptance criteria mapping was not completed because the gate is red; fix the two failures first.
