# Tasks: Parked flows in sync runs, Keen 4

Builds against Keen 4 and Keystone in their job worktrees through the gitignored `composer.local.json` (D-5): `COMPOSER=composer.local.json composer update`.

## Group 1: Parked steps in sync runs
depends on: none
files: src/Domains/Run/Enums/StepType.php, src/Domains/Run/Services/Engine.php, src/Impex.php, tests/Feature/SyncRunTest.php, tests/Fixtures/Flows.php
criteria: 1, 2, 3, 4, 5

- [ ] 1.1 Write failing tests: signal park/resume, timeout, sleep, redelivery of parked steps
- [ ] 1.2 Add `StepType::isExecutable()`; guard `executeStep()`; filter `driveToCompletion()`
- [ ] 1.3 Run composer test:unit; all green

## Group 2: Keen 4 history, stray requests, install
depends on: none
files: composer.json, bin/composer-local.php, ring-master.yml, config/impex.php, src/ImpexServiceProvider.php, src/Mcp/ImpexServer.php, tests/TestCase.php, tests/Feature/HistoryTest.php, tests/Feature/ConfigPatternTest.php, tests/Feature/ComposerTest.php, openapi.json, client/, README.md, UPGRADE.md, CHANGELOG.md
criteria: 6, 7, 8, 9, 10, 11, 12

- [ ] 2.1 Write tests: flags and defaults, route on/off, tool on/off/once, stray requests refused, composer constraint
- [ ] 2.2 Config flags, provider route, server `createContext()`, `^4.0`, `preventStrayRequests()`, composer-local and ring-master.yml
- [ ] 2.3 Regenerate `openapi.json` and `client/`; docs
- [ ] 2.4 Run composer test:unit; all green
