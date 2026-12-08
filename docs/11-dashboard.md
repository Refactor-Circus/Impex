# Dashboard

Impex ships no PHP UI. Since v2.0.0 it is a JSON API and an MCP server, and
the optional dashboard is [Atrium](https://github.com/Refactor-Circus/Atrium).
Since v2.1.0 the module needs Atrium 2.1 (shared API `2.0`); Atrium 2.0
refuses it.

## Atrium 2.1

Impex ships its own Atrium front-end module, which renders the screens,
widgets, search and the settings panel that Impex 0.x drew itself: runs, a
run's steps, owners and signals, the message ledger, flows, channels and
subscriptions. A message's page also retries it, unchanged or edited: a JSON
body in a form, a CSV body in a grid, anything else in a line editor, with a
plain-words summary of the changes before sending (see
[Replaying a message](07-ledger.md#replaying-a-message)). Its Vue sources live in `atrium/` and build into the committed
`dist/atrium/` (`atrium.js`, its chunks and `atrium.css`), which `composer.json`
declares under `extra.atrium`. Atrium discovers the module from Composer's
metadata and injects it into its page, so hosts never run Node; Impex has no
Composer dependency on Atrium. The module calls
Impex's [HTTP API](09-api.md) through the generated
`@refactor-circus/impex-client` TypeScript package, so the dashboard and the
API can never disagree.

Install and configure the integration on Atrium's side. Its settings live under
`atrium.integrations.impex.*` in Atrium's config, and Impex needs no setting
of its own beyond keeping its API on (`impex.routes.enabled`, the default).
Atrium 2.1's page signs in to Passport's `api` guard with the `laravel_token`
cookie, which Impex's default `auth:api` route middleware accepts; with
another guard on `impex.routes.middleware`, make sure the page's requests
satisfy it. See Atrium 2.1's documentation for the setup.

## What it reads

The integration uses the same endpoints as any other API client, plus three
that exist for dashboards:

| Endpoint | Feeds |
|---|---|
| `GET impex/stats` | The run status and recent failures widgets, the message volume widget and the active-runs badge |
| `GET impex/search?q=` | Atrium's search: runs by flow name or run id prefix |
| `GET impex/settings-summary` | The read-only settings panel: retention, limits, artifacts and preview size |

See [Dashboard endpoints](09-api.md#dashboard-endpoints) for their shapes and
[OpenAPI and the TypeScript client](09-api.md#openapi-and-the-typescript-client)
for the client.

## Who sees what

The dashboard sees what the API lets the signed-in user see.
`impex.routes.middleware` decides who may call the API at all. With
`impex.authorization.enabled` on, every call is checked against the policies in
`impex.policies`, and lists, counts and search cover only the runs the user
owns and those runs' messages, unless the user holds `impex.runs.view` (and
`impex.messages.view`), which shows every one. The widgets follow the stats
endpoint, the settings panel needs `impex.settings.view`, and each screen
shows its no-access state on a `403`. See
[Ownership](08-ownership.md#authorizing-the-api) and the README's
[Permissions](../README.md#permissions).

Runs with no owner, such as scheduled and channel runs, are therefore visible
only to holders of `impex.runs.view` while authorization is on.

> **Gate the API carefully.** It reads every payload that has crossed your
> application boundary.

## Upgrading from Impex 0.x

The Atrium plugin, its views and translations, its config sections, its
Pennant feature, its Blade directive and its publish tags were removed in
v2.0.0. The [CHANGELOG](../CHANGELOG.md)'s v2.0.0 upgrade note lists each one
and where its setting went.
