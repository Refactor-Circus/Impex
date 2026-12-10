VERDICT: PASS

# Gate, round 2

- `composer test`: PHPStan passed (0 errors), Pint passed, type coverage 100.0%, Pest 547 passed (22680 assertions).
- `composer lint:check`: Pint passed.
- `composer exec ringside check`: "ringside: check passed."

## Acceptance criteria

1. tests/Feature/ComposerTest.php: "requires keen and keystone 3 and no other suite package", "needs cortex 3 only to test against it, and never suggests it", "has no suggest key…", "aliases main as the 3.0 branch".
2. src/ImpexServiceProvider.php (Keen::authorizeHistory); tests/Feature/HistoryTest.php (Keen::allowsHistory cases).
3. src/Mcp/Tools/ListImpexHistoryTool.php deleted; HistoryTest "declares 37 tools and no history tool of its own", "offers Keen's list-impex-history-tool while Impex audits, and not once auditing is off".
4. HistoryTest "serves impex.history.index at /impex/history behind impex.routes.middleware" and the status cases.
5. src/Domains/Message/Events/MessageReplayedActionEvent.php; MessageReplayTest "announces the replay, with an audit entry…".
6. tests/ArchTest.php forbidden-name scan and Cortex arch rule.
7. tests/TestCase.php, tests/CortexTestCase.php, tests/Cortex/CortexTest.php (registers server, tools tagged impex, overrides, agent call, "stays out of Cortex when turned off").
8. config/impex.php; tests/Feature/ConfigPatternTest.php.
9. openapi.json, client/ regenerated, dist/atrium/build.json; OpenApiTest, ClientTest, AtriumModuleTest pass.
10. CHANGELOG.md, UPGRADE.md; DocsTest CHANGELOG/UPGRADE cases.
11. Docs updated; DocsTest "describes history as served by Keen", "describes Cortex as picking Impex up on its own", README Keen case.
12. Changed tests limited to those named in tasks.
13. `composer test` passes.
