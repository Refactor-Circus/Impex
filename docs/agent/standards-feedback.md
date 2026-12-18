# Standards Feedback

Every time work has to break a standard, add a row. `/ring-master-discover-standards` reads this log, so changes to the shared standards are based on evidence.

| Date | Spec | Standard | Deviation | Why |
| --- | --- | --- | --- | --- |
| 2026-12-04 | Atrium 2.1 suite upgrade (v2.1.0) | architecture/dependencies | `laravel/passport` is in `require`, and `impex.routes.middleware` defaults to `['api', 'auth:api']` | User decision 2026-12-04: Passport by default with Atrium 2.1. Atrium 2.1's page signs in to the API with Passport's cookie, so every suite API defaults to Passport's `api` guard |
| 2026-12-07 | Suite config pattern (v2.1.0) | architecture/configuration | `impex.routes.enabled` and `impex.mcp.web.enabled` default on (local MCP on only while `APP_ENV` is `local`), departing from "optional behaviour is an opt-in flag that defaults to false" | User decision 2026-12-07: every suite API, authorization and web MCP on by default, same settings pattern across all packages |
| 2026-12-08 | Message replay (v2.1.0) | architecture/configuration | `impex.messages.replay.enabled` defaults on, departing from "optional behaviour is an opt-in flag that defaults to false" | User decision 2026-12-08: replay is on by default; who may replay is gated by the `impex.messages.replay` / `impex.messages.replay-any` abilities, and `replay-any` is granted to no role |
| 2026-12-18 | 2026-12-18-1803-parked-flows-in-sync-runs-keen-4 | architecture/configuration | `impex.keen.history.routes` / `.mcp` default `true`, departing from "optional behaviour is an opt-in flag that defaults to false" | Decided during build, pending owner review (D-2): Keen 4's upgrade guide turns history on for signed-in/staff surfaces, and Impex's API sits behind `auth:api`; keeps the history Impex served under Keen 3 |
