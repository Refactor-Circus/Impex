# Standards Feedback

Every time work has to break a standard, add a row. `/ring-master-discover-standards` reads this log, so changes to the shared standards are based on evidence.

| Date | Spec | Standard | Deviation | Why |
| --- | --- | --- | --- | --- |
| 2026-12-04 | Atrium 2.1 suite upgrade (v2.1.0) | architecture/dependencies | `laravel/passport` is in `require`, and `impex.routes.middleware` defaults to `['api', 'auth:api']` | User decision 2026-12-04: Passport by default with Atrium 2.1. Atrium 2.1's page signs in to the API with Passport's cookie, so every suite API defaults to Passport's `api` guard |
