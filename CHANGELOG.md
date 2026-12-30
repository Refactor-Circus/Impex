# Release Notes

## [Unreleased](https://github.com/Refactor-Circus/Impex/compare/v4.0.1...HEAD)

Outbound channels now work as inbound ones do: the message is recorded first, then the work is queued. Breaking for anyone who reads the outcome of `Impex::send()` or registers a transport; see UPGRADE.md.

### Breaking

- `dev-main` is now aliased to `5.0.x-dev`.
- `Impex::send()` records the message, queues a run that sends it and returns. `Receipt` holds `messageId` and `runId` only and means accepted: `successful`, `failed()`, `statusCode`, `durationMs`, `error` and `response` are gone. The outcome is on the message.
- `Transport` has two methods: `endpoint(ChannelConfig, OutboundMessage): string` and `send(ChannelConfig, OutboundMessage): TransportResult`. Transports no longer record; Impex does.
- `messages.run_id` is only the run that caused a message. The run a message started, which inbound messages kept in `run_id`, is `started_run_id`. The migration moves existing rows.
- Pinging a subscription (API, subscriber API, MCP) queues the ping and answers `202` with `message_id` and `run_id` instead of the endpoint's answer.
- A stream that is not JSON throws `NonJsonPayloadException` from `Impex::send()` and is not recorded; it used to be a failed receipt and a failed message.
- `Impex::retry()` refuses a run that was rolled back (`CannotRetryRunException`, `409`).
- The `run()` calls made inside a database transaction start their run when it commits.

### Added

- Automatic retries for outbound messages: `retry` (`tries`, `backoff`) per channel over `impex.outbound.retry`, by default 5 tries waiting 1, 5, 15 and 60 minutes. A 400, 413, 415 or 422 is not retried.
- Channels in both directions start the flow they name (`flow`) or the one a `ChannelHandler` picks (`flow_handler`). An outbound channel with neither runs the built-in `impex:send` flow. A flow sends the message that started it with `$this->deliver()`, and reads its id with `$this->messageId()`.
- `$this->deliver(MyDelivery::class)` sends through an action of the application's own that wraps `DeliverMessage`.
- A channel's flow whose `handle()` takes no argument is not given the payload, so its run keeps no copy of the body.
- `OutboundMessage::$builder` names a `MessageBuilder` that builds the payload at each attempt from a reference, which is all the ledger then holds.
- `Impex::report($messageId, TransportResult $result)` writes the outcome of a send on its message, for a channel flow that sends with an action of its own instead of `$this->deliver()`.
- `OutboundMessage::idempotencyKey` is honoured: the same key on a channel is one message and one run.
- Messages have `started_run_id`, `sent_at` and `response_preview`; the API, MCP, client and Atrium's message page show them. The `run` filter matches the run that caused a message and the one it started.
- A message sent from inside a flow is linked to its run and step without passing `links`.
- A send to the channel that started the sending flow, directly or through others, is refused (`ChannelLoopException`).
- An outbound message for a paused flow is accepted and held until the flow is resumed.
- `ActionBuilder::backoff()` sets the waits between a step's attempts; one longer than the queue can delay is a timer. An exception implementing `DoNotRetry` fails its step or batch item at once. A step with several tries keeps every attempt's error under `error.attempts`.
- `impex:tick` starts pending runs whose first job was lost.

### Fixed

- `Impex::retry()` failed again at once when a step had used all its attempts. The failed steps, batch items and child runs now get a fresh set.
- A step whose worker died was put back to pending but never queued again, so its run hung. It is queued again now, and fails if its workers keep dying.
- Cancelling a run stops its queued steps, which still ran once a worker reached them.
- A streamed body with a multi-byte character across a 64 KB boundary was stored with that character replaced.

## [v4.0.1](https://github.com/Refactor-Circus/Impex/compare/v4.0.0...v4.0.1) - 2026-12-30

Released as v4.0.1, a patch release with no change for consumers.

### Changed

- Development tooling: the agent workflow plugin and its shared standards package are no longer dev dependencies (`require-dev`, the Composer repositories and plugins, CI, `.gitignore` and the agent hooks), and `AGENTS.md` points only at the package's own standards in `docs/agent/`.
- The old agent spec records under `docs/agent/specs/` are removed; git history keeps them.

## [v4.0.0](https://github.com/Refactor-Circus/Impex/compare/v3.0.2...v4.0.0) - 2026-12-21

Released as v4.0.0, a major release. See UPGRADE.md.

### Breaking

- Require `refactor-circus/keystone` `^4.0` (and `refactor-circus/cortex` `^4.0` in `require-dev`). `dev-main` is now aliased to `4.0.x-dev`.
- Require `refactor-circus/keen` `^4.0`. Keen 4 serves a package's history only where the package asks: Impex registers `GET impex/history` with `Keen::historyRoutes('impex')` in its route group and adds `list-impex-history-tool` from `Keen::historyTools('impex')` in `ImpexServer::createContext()`, behind the new `impex.keen.history.routes` / `impex.keen.history.mcp` flags (both `true` by default; `IMPEX_KEEN_HISTORY_ROUTES`, `IMPEX_KEEN_HISTORY_MCP`). Every history read now needs a signed-in user. Cortex 4 reads the server's context, so its agents see the history tool as `impex__list-impex-history-tool` while the flag is on. See UPGRADE.md.

### Changed

- Require `laravel/mcp` `^1.3`, up from its earlier minimum: past both fixed advisories (the OAuth redirect, fixed in 1.0.1, and the client redirect SSRF, fixed in 1.2.1).

### Fixed

- `Impex::runSync()` and `Flows::run()` no longer execute the signal or timer step a parked run waits on. The sync driver claimed it as an action, failed it, and the run could then never time out or wake from a sleep. A parked run now comes back `waiting` with its step untouched, and resumes once when the signal arrives or the timer fires. `Engine::executeStep()` executes only action and rollback steps (`StepType::isExecutable()`), so redelivering a parked step is a no-op too.
- `composer local:update` resolves the sibling checkouts again (the generated `composer.local.json` accepts their `dev-main`), and a new worktree regenerates it instead of copying the checkout's, which could predate a repository (`refactor-circus/keen`) and fail to install.
- The scheduled `impex:tick` now runs in the foreground with a five-minute overlap lock, instead of in the background with Laravel's 24-hour default. On a serverless scheduler (Vapor) a backgrounded tick stalled once the invocation was frozen, with its lock held, and a killed tick's lock skipped every sweep for a day, so lapsed leases and due timers waited (timers fired about 50 minutes late in production). Both are configurable: `impex.timers.background` (`IMPEX_TICK_IN_BACKGROUND`) and `impex.timers.overlap_minutes` (`IMPEX_TICK_OVERLAP_MINUTES`).
- Composer no longer ignores `PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`, `PKSA-88pq-9bwm-q4nh`: Packagist has corrected those advisories' version ranges, so the ignore entries are no longer needed.

## [v3.0.2](https://github.com/Refactor-Circus/Impex/compare/v3.0.1...v3.0.2) - 2026-12-10

### Changed

- Require `laravel/mcp` `^1.3`, up from its earlier minimum: past both fixed advisories (the OAuth redirect, fixed in 1.0.1, and the client redirect SSRF, fixed in 1.2.1).

### Fixed

- Composer no longer ignores `PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`, `PKSA-88pq-9bwm-q4nh`: Packagist has corrected those advisories' version ranges, so the ignore entries are no longer needed.

## [v3.0.1](https://github.com/Refactor-Circus/Impex/compare/v3.0.0...v3.0.1) - 2026-12-10

### Changed

- Require Laravel `^13.46` (`laravel/framework`), up from `^13.35`.

### Fixed

- Composer could not install any Laravel 13 release: Packagist lists two advisories, `PKSA-4hy6-m98j-dz9f` and `PKSA-8qx3-n5y5-vvnd`, with version ranges that match every later release. `composer.json` now ignores those two IDs; the issues they describe were fixed in Laravel 13.27.0 and 12.1.1.

## [v3.0.0](https://github.com/Refactor-Circus/Impex/compare/v2.1.0...v3.0.0) - 2026-12-09

Released as v3.0.0, with Keystone 3.0, Keen 3.0 and Cortex 3.0.

Impex moves to the suite's 3.0 split: Keystone keeps only generic helpers, Keen owns auditing and serves every package's history, and Cortex offers every package to its agents on its own. Impex's history keeps its route, name, tool name and rule, now served by Keen; nothing else in Impex's API changes. See [UPGRADE.md](UPGRADE.md).

### Breaking

- **The suite moves in lockstep.** `refactor-circus/keystone` is required at `^3.0` (it was `^2.1`), and `refactor-circus/cortex`, a development dependency, at `^3.0`. Every suite package an application uses needs its Keystone 3 release first. The branch alias is `3.0.x-dev`.
- **`refactor-circus/keen` is required** (`^3.0`). Keen records Impex's changes (while `impex.audit.enabled` is on, the default) and serves Impex's history, so an application installing Impex 3 gets Keen and must run its migrations.
- **`RefactorCircus\Impex\Mcp\Tools\ListImpexHistoryTool` is removed**, with its entry in `ImpexServer::TOOLS`, which now lists 37 tools (it listed 38). Keen adds the history tool, `list-impex-history-tool`, to Impex's MCP server itself, so MCP clients see the same tool name. Code or tests that name the class, or that counted 38 tools, change.
- **`MessageReplayedActionEvent` implements Keen's `RefactorCircus\Keen\Audit\Contracts\Auditable`** (it implemented Keystone 2's, which Keystone 3 no longer has).

### Changed

- Keen serves Impex's history: `GET impex/history` keeps its path, its name (`impex.history.index`) and its middleware (`impex.routes.middleware`), and `list-impex-history-tool` keeps its name. Impex's rule is unchanged and is now registered with `Keen::authorizeHistory('impex', …)` from `ImpexServiceProvider::boot()`: a guest is refused, the whole history needs `impex.audit.view`, one record's history needs `view` on the record (`viewAny` on its class once it is deleted).
- The history route answers Keen's `404` texts: `Auditing is turned off for this package.` while `impex.audit.enabled` is off, and `No audit log is available.` when reading the audit log is switched off (it answered `No audit log is installed. Install refactor-circus/keen to record history.`). `openapi.json` and `@refactor-circus/impex-client` are regenerated for them.
- With `impex.audit.enabled` off, Keen records nothing of Impex's and does not offer `list-impex-history-tool`.
- Cortex 3 offers Impex to its agents on its own: Impex no longer registers itself with Cortex, and the `impex.cortex` keys (`enabled`, `server`, `tools`) keep their meaning, read by Cortex. `impex.cortex.enabled` set to `false` keeps Impex out of Cortex.
- `refactor-circus/cortex` is no longer suggested (the `suggest` key is gone); it stays a development dependency for Impex's own Cortex tests. Nothing in Impex names a Cortex class.
- The Auditing and Cortex banners in `config/impex.php` describe Keen and Cortex 3; no key, env variable or default changes.

## [v2.1.0](https://github.com/Refactor-Circus/Impex/compare/v2.0.0...v2.1.0) - 2026-12-09

Impex moves to Atrium 2.1, released with the rest of the suite. Atrium 2.1's front end is Nuxt 4 with shared API `2.0`, and its API signs in with Passport, so Impex's Atrium module is rebuilt against the 2.1 SDK and Impex's operator API now signs in with Passport by default too.

Impex can replay a ledger message: unchanged, or with its body edited, through the path the original took, from the API, MCP and the Atrium message page. The ledger stays write-once: the original never changes, and the replay is a new message linked to it.

Every channel now carries JSON only, whatever its transport, mail included: a mail channel sends a JSON payload that its mail handler builds the mail from.

### Breaking

- **The Atrium module needs Atrium 2.1.** `dist/atrium/` is built against the Atrium 2.1 SDK and declares shared API `2.0` (`dist/atrium/build.json`). Atrium 2.0 refuses it; Atrium 2.1 refuses a module built for `1.x`. Upgrade Atrium with Impex.
  
- **The operator API needs Passport's `auth:api`.** `impex.routes.middleware` now defaults to `['api', 'auth:api']` (it was `['api']`), so a guest gets `401`. The inbound channel endpoints (`impex.routes.channel_middleware`, signature-authenticated) keep `['api']`; the subscriber API, where a vendor's client-credentials token has no user for `auth:api`, gets Passport's token check instead (below).
  
- **`laravel/passport` is required** (`^13.12`).
  
- **Impex checks its own permissions.** Impex now defines 27 abilities in Keystone's `Abilities` (`ImpexAbilities`; see the README's Permissions table) and its policies ask them. Ownership still allows on its own: a run's owners may do anything with it, and whoever created a channel or subscriber may manage it and its subscriptions. Everything that was open to anyone signed in now needs an ability: listing runs, messages, channels, subscribers and subscriptions (`impex.*.view`, or owning one; listing runs also passes with `impex.runs.start`, channels with `impex.channels.create`, subscribers with `impex.subscribers.create`), starting a flow (`impex.runs.start`), reading the flow catalogue (`impex.flows.view`), reading the application's channels (`impex.channels.view`), creating channels and subscribers (`impex.channels.create`, `impex.subscribers.create`), listing streams on the operator API and over MCP (`impex.streams.view`), the settings summary (`impex.settings.view`, it was `viewAny` on runs) and the whole history (`impex.audit.view`; one record's history needs `view` on it). A holder of a `view` ability lists every record, not only their own. Exporting a subscription asks the new `export` policy method (it was `update`), and listing deliveries `viewAny` on `DeliveryModel` with the subscription (it was `view` on the subscription). Without a role store, Keystone asks your Gate, which denies an ability nobody defined.
  
- **The JSON API and the web MCP server are on by default, and the shared config sections follow the suite's one pattern.** `impex.mcp.web.enabled` now defaults to `true` (it was `false`), behind `['api', 'auth:api']` (it had no middleware), so `/mcp/impex` is served unless you turn it off; `impex.routes.enabled` stays on. `impex.mcp.local.enabled` is on only while `APP_ENV` is `local` (it was `false`). Each switch reads an env variable: `IMPEX_ROUTES_ENABLED`, `IMPEX_MCP_WEB_ENABLED`, `IMPEX_MCP_LOCAL_ENABLED`, `IMPEX_AUTHORIZATION_ENABLED`, `IMPEX_AUDIT_ENABLED`, `IMPEX_CORTEX_ENABLED`. The sections are listed in the suite's order: `routes`, `mcp`, `authorization`, `policies`, `audit`, `cortex`.
  
- **`impex.authorization` is now `impex.authorization.enabled`.** Its meaning is the suite's: on (the default), the API and MCP tools check Impex's policies and abilities; off, every signed-in caller passes Impex's ability checks (the route middleware still authenticates them, and listings are no longer limited to the caller's own records). A published v2.0 config whose `authorization` is a plain boolean is still read.
  
- **The subscriber API verifies the token by default.** `impex.routes.subscriber_middleware` now defaults to `['api', CheckToken::class]` (Passport's `Laravel\Passport\Http\Middleware\CheckToken`); it was `['api']`, under which `OAuthClientResolver` took the client from a bearer token's `aud` claim that nothing had verified, so a forged token could act as any subscriber. A published config that sets the key keeps its value: make sure it names OAuth middleware.
  
- Inbound channels take JSON only. A request whose content type is not `application/json`, `application/*+json` or `application/x-ndjson` is answered `415`, and a body that does not parse as its type (an empty one, or an NDJSON line that is not JSON, included) `422`. Both are recorded in the ledger as failed (with the error, without the idempotency key) and start no flow. A signature is still checked first (`403`).
  
- Outbound channels send JSON only, on every transport. `ChannelSender` (and so `Impex::send()`) throws `NonJsonPayloadException` for a payload that is not valid JSON, before anything leaves or is recorded; `Impex::send()` with a string sends it only when it is JSON. A payload without a `Content-Type` header is sent as `application/json`.
  
- `OutboundMessage` loses `mailable`, and `OutboundMessage::mail()` is removed: a Mailable is no longer sent through a channel (see below).
  
- A streamed send (`OutboundMessage` `stream`) must be JSON: one document (`application/json`, the default) or NDJSON (`application/x-ndjson`); any other content type throws `NonJsonPayloadException`. The stream is checked as it is written (`Support\JsonStreamValidator`, `Support\ValidatingStream`): the first invalid byte stops the send (an HTTP upload aborts) and fails the receipt with the byte `offset`, recorded in the ledger. A file channel writes a stream to a temporary path and moves it into place only once all of it was JSON. A streamed body is now kept by the body policy (in the row or as an artifact, copied from a spool without being held) instead of by size alone, and replays unchanged; an NDJSON body cannot be edited (`MessageBodyResource` reason `ndjson`).
  
- Mail channels send a JSON payload, and the channel's mail handler builds the mail from it: a class implementing `Contracts\MailHandler` (`build(array $payload, ChannelConfig $channel): Mailable`), named in `options.handler`. Without one, `Mail\DefaultMailHandler` mails a subscription delivery as its digest (as before) and any other payload as its pretty-printed JSON with the channel's `subject`. The ledger records the JSON payload for a mail, not the MIME message; with `store_headers`, the mail's `to`, `subject` and `message-id` are kept as headers.
  
- File channels write the JSON payload; name their `path` `.json` (the examples now do).
  
- A ledger message whose body is not JSON (recorded before this release, or by the application's own `impex` mailer) cannot be replayed, edited or not: a `422`. Only a JSON body can be edited.
  
- `MessageBodyResource` loses `syntax` and gains the reason `not_json`; `BodySyntax` is removed.
  
- Mail recording is removed: the `impex` mail transport (`RecordingMailTransport`), the `RecordSentMail` listener and the `impex.mail` config (`channel`, `record_unwrapped`). Only mail sent through a mail channel is in the ledger; the application's own mail, notifications and password resets are not.
  
- `Impex::http()` and `Impex::record()` are unchanged and exempt from the JSON-only rule: they record traffic as it went over the wire, in any format, and are not channel sends. Their messages replay only when the body is JSON on a still-configured channel.
  

### Upgrading

1. Upgrade Atrium to 2.1 together with Impex 2.1 (and the rest of the suite at 2.1).
2. Install Passport once in the host: `php artisan passport:install`, put the `api` guard on the `passport` driver in `config/auth.php` (`'api' => ['driver' => 'passport', 'provider' => 'users']`) and add `Laravel\Passport\HasApiTokens` to the user model. Atrium 2.1's page runs `CreateFreshApiToken`, so the Impex module signs in with Passport's `laravel_token` cookie; other API clients send a Passport access token.
3. To keep another guard, publish the config and set `impex.routes.middleware` yourself, for example `['api', 'auth:sanctum']`. A published `config/impex.php` that already sets `middleware` keeps its value.
4. Tests that call the operator API sign in to the `api` guard: `$this->actingAs($user, 'api')` or `Passport::actingAs($user)`.
5. Grant the new permissions. With refactor-circus/guardian, run `php artisan guardian:sync-permissions` to create them, then grant them to your existing roles by hand (new built-in roles get their `grantTo` abilities automatically: `admin` all of them, `member` `impex.flows.view`). Without a role store, define them on the Gate (`Gate::define('impex.runs.start', ...)`, or a `Gate::before` for your operators). Users who start flows need `impex.runs.start`; operators who saw every run with authorization off on an operator stack can now hold `impex.runs.view` and `impex.messages.view` instead.
6. Republish `config/impex.php` (`php artisan vendor:publish --tag=impex-config --force`) or edit yours: change `'authorization' => true` to `'authorization' => ['enabled' => true]` (the plain boolean is still read), and set `impex.mcp.web.enabled` to `false` if you do not want `/mcp/impex` served. A published config that keeps `'mcp' => ['web' => ['enabled' => false, ...]]` keeps the web server off; make sure `impex.mcp.web.middleware` names an authentication middleware before turning it on. Tests that rely on authorization off set `impex.authorization.enabled` to `false`.
7. If you published `config/impex.php` with `'subscriber_middleware' => ['api']`, change it to `['api', \Laravel\Passport\Http\Middleware\CheckToken::class]` or your own OAuth middleware. Tests that call the subscriber API with a stand-in resolver can skip the check with `$this->withoutMiddleware(CheckToken::class)`.
8. Run the new migration (`2026_12_08_000001_add_impex_message_replay_columns`, which adds `replayed_from_id`, `replayed_by_type`, `replayed_by_id` and `body_edited` to `impex_messages`). If you published the migrations, publish again (`php artisan vendor:publish --tag=impex-migrations`).
9. Grant the new abilities. `admin` is granted `impex.messages.replay` by default; `impex.messages.replay-any` is granted to no role, since replaying a message that succeeded sends it a second time. With refactor-circus/guardian, run `php artisan guardian:sync-permissions` and grant them to existing roles by hand.
10. A published `config/impex.php` needs nothing: replay reads `impex.messages.replay.enabled` (on) and `impex.messages.replay.editable_max_bytes` (1 MiB) with those defaults. Add the `replay` block under `messages` to change them.
11. Make every channel JSON. Ask upstreams that post to an inbound channel to send `application/json`. For outbound sends, pass an array or a JSON string to `Impex::send()`; make a `stream` JSON or NDJSON (and set `Content-Type: application/x-ndjson` for NDJSON), and rename file channel paths to `.json`.
12. Give each mail channel a handler. Where you sent `OutboundMessage::mail(new LowStockMail($sku))`, send `Impex::send('ops-mail', ['sku' => $sku])` and build the mail in a handler:

   ```php
   final class LowStockMailHandler implements \RefactorCircus\Impex\Domains\Channel\Contracts\MailHandler
{
public function build(array $payload, ChannelConfig $channel): Mailable
{
return new LowStockMail($payload['sku']);
}
}

'ops-mail' => ['direction' => 'outbound', 'transport' => 'mail', 'options' => ['to' => 'ops@example.com', 'handler' => LowStockMailHandler::class]],


   ```
A subscription delivered by mail needs no handler: `DefaultMailHandler` sends its digest.
13. Remove the `impex` mailer from `config/mail.php` (point `default` back at the real mailer) and the `mail` block from a published `config/impex.php`. The application's own mail, notifications and password resets are no longer in the ledger; to keep a mail there, send it through a mail channel with a handler.

### Changed

- `refactor-circus/keystone` (and `refactor-circus/cortex`, a development dependency) are required at `^2.1`; the branch alias is `2.1.x-dev`.
  
- `openapi.json` documents the `401` answer on every operator operation, and its version is `2.1.0`; `@refactor-circus/impex-client` is `2.1.0` (`github:refactor-circus/impex#v2.1.0&path:/client`).
  
- The MCP web transport ships enabled behind `['api', 'auth:api']`.
  
- The route switch and the channel and subscriber route stacks are read through Keystone's `Package::flag()` with hard defaults (`routes.enabled` on, `channel_middleware` `['api']`, `subscriber_middleware` `['api', CheckToken::class]`).
  
- PHPStan points Larastan at the package's own `config/` directory (`configDirectories`), so the `env()` calls there are checked as config.
  
- `ReceiveMessageController` starts its channel's flow through `InboundProcessor`, which a replay shares.
  
- A mail message replays like any other outbound one: its (edited) JSON payload goes back through the channel's mail handler and is sent again.
  

### Added

- `RefactorCircus\Impex\Support\Authorization\ImpexAbilities`: the `impex.*` abilities with descriptions and default roles, defined from `ImpexServiceProvider::boot()`, and `viewer()`, which lifts the "only your own" limit from a listing for a holder of its `view` ability.
  
- Policy methods `RunPolicy::viewSettings()`, `ChannelPolicy::viewConfigured()`, `SubscriptionPolicy::export()` and `SubscriptionPolicy::viewStreams()`; `DeliveryPolicy::viewAny()` takes the subscription.
  
- `POST impex/messages/{message}/replay` (`impex.messages.replay`) and `replay-message-tool`, sharing `ReplayMessageAction` and `ReplayMessageData` (`body`, optional: absent replays the original unchanged). Inbound, the body is recorded on its channel and handed to the channel's flow through the same `InboundProcessor` the channel endpoint uses (profile, flow, queue), starting a new run; outbound, it is sent again through `ChannelSender` and the channel's transport, to the endpoint the original went to, with the channel's headers, signing and endpoint guard. Answers `201` with the new message. `MessageReplayingActionEvent` and `MessageReplayedActionEvent`; the latter is `Auditable`: its entry is about the original and records the replay's id and a summary of the edit (lines added and removed, sizes, sha256s), never the body.
  
- `GET impex/messages/{message}/body` (`impex.messages.body.show`) and `show-message-body-tool`, sharing `ShowMessageBodyAction`: the full body for an editor when it can be edited (`MessageBodyResource`: `available`, `editable`, `reason`, `body`, `content_type`, `editable_max_bytes`), otherwise why not (`not_kept`, `artifact_missing`, `binary`, `not_json`, `too_large`). Needs `view` on the message, as showing it does.
  
- A replay is refused with a `422` when the body was not kept or its artifact is gone, when the channel is gone, disabled, faces the other way or (inbound) starts no flow, when the body is not JSON (edited or not), when a body is sent for a binary one, when an edit is over the editable limit or is not valid JSON, and while replay is switched off.
  
- Abilities `impex.messages.replay` (a failed message: an error, an answer of 400 or more, a bad signature, or an inbound message whose run failed; `admin`) and `impex.messages.replay-any` (any message; no role), asked by `MessagePolicy::replay()`. `MessageModel::failed()` says which messages failed.
  
- Config `impex.messages.replay.enabled` (`IMPEX_MESSAGE_REPLAY_ENABLED`, on) and `impex.messages.replay.editable_max_bytes` (`IMPEX_MESSAGE_REPLAY_EDITABLE_MAX_BYTES`, 1 MiB).
  
- `MessageResource` carries `replayed_from_id`, `replayed_by_type`, `replayed_by_id` and `body_edited`, and `GET impex/messages` (and `list-messages-tool`) filters by `replayed_from`.
  
- The Atrium message page offers Retry (unchanged) and, for a JSON body, Edit and retry. The body is edited only in a form, never as raw text: fields typed by their value and kept that type, nested objects as collapsible sections, arrays of objects as tables with rows to edit, add, delete and reorder and nested cells opened in their own editor, other arrays as lists. The form writes the body back in its own layout, byte for byte when untouched. Review lists the changes in plain words ("lines row 1 qty: 2 → 3"). A body too large for the form or the editable limit says why and can still be retried unchanged; one that is not JSON says why and offers neither, since channels carry JSON only. Both the original and its replays link to each other.
  

## [v2.0.0](https://github.com/Refactor-Circus/Impex/compare/v0.1.0...v2.0.0) - 2026-11-28

Impex is now a JSON API and an MCP server, with no PHP UI. The Atrium PHP plugin is gone; Impex ships its Atrium front-end module (built JavaScript, declared in `extra.atrium`), which Atrium v2 loads and which calls the API through the new TypeScript client.

### Upgrading: the Atrium UI moved to Atrium v2

- **The Atrium UI was removed.** Impex no longer registers an Atrium plugin, screens, widgets, a search source, a settings panel, a nav badge or the run link, and no `atrium.impex.*` route exists. To keep a UI, install Atrium v2: its Impex integration replaces all of it and calls Impex's JSON API through `@refactor-circus/impex-client`. Keep `impex.routes.enabled` on (the default), since Atrium v2 needs the API.
- **The Atrium config keys moved to Atrium.** `impex.ui.enabled`, `impex.atrium.features`, `impex.atrium.show_all` and `impex.atrium.run_link.screens` are removed from `config/impex.php` and are no longer read. Their settings move to Atrium's `atrium.integrations.impex.*` keys; see Atrium v2's upgrade guide. Delete the `ui` and `atrium` sections from a published `config/impex.php`.
- **`ImpexSupportFeature` was removed** (`RefactorCircus\Impex\Atrium\Features\ImpexSupportFeature`). Remove any `Feature::for(null)->deactivate(ImpexSupportFeature::class)` call and any reference in your config. A Pennant value stored under its name is no longer read and can be purged.
- **The `impex-views` and `impex-lang` publish tags were removed**, with `resources/views` and `lang/`. Every view and translation belonged to the Atrium UI. Delete any published copies under `resources/views/vendor/impex` and `lang/vendor/impex`.
- **Operator mode has no API equivalent yet (see D-006).** `impex.atrium.show_all` let dashboard operators see and handle every run. Nothing replaces it in this release: with `impex.authorization` on, lists, stats and search cover the caller's own runs; with it off, nothing is scoped. A host that needs operators can serve the API with authorization off on an operator-only route stack, or wait for a follow-up that adds a policy ability for it.
- **`@impexCan` and `RefactorCircus\Impex\Atrium\ScreenAccess` were removed.** Ask the Gate about Impex's models directly (`Gate::allows('cancel', $run)`), which reaches the policies in `impex.policies`.
- **Atrium and PennantPlus are no longer suggested.** `refactor-circus/atrium` is gone from `suggest` and `conflict`, `refactor-circus/pennantplus` from `suggest`. `extra.atrium` now declares only the built front-end module and its integration manifest (no plugin class). `refactor-circus/keystone` is still Impex's only suite dependency.

### Added

- **Three dashboard endpoints** in the `Run` domain, each authorized by `viewAny` on `RunModel` (`401` for a guest, `403` for a refused user) and scoped to the caller's own runs while `impex.authorization` is on:
  
  - `GET impex/stats` (`impex.stats.show`): runs per status (every `RunStatus`, zero-filled), the active run count, the five latest failed runs and the inbound and outbound message counts over the last 24 hours. `messages` is `null` when the caller may not `viewAny` `MessageModel`.
  - `GET impex/search?q=` (`impex.search.index`): runs whose flow contains `q` or whose id starts with it (`%`, `_` and `\` match literally), newest first, as a `RunResource` collection. `q` is trimmed and 1–255 characters; `limit` is 1–25, default 5.
  - `GET impex/settings-summary` (`impex.settings-summary.show`): the effective `retention`, `limits` and `artifacts` settings and `preview_bytes`, a fixed list of keys, so nothing a host adds under those sections is exposed.
  
  They call `ShowRunStatsAction`, `SearchRunsAction` and `ShowSettingsSummaryAction`, which dispatch `RunStatsShowingActionEvent`/`RunStatsShownActionEvent`, `RunsSearchingActionEvent`/`RunsSearchedActionEvent` and `SettingsSummaryShowingActionEvent`/`SettingsSummaryShownActionEvent`. They have no MCP tools: they are declared exceptions to the parity rule, and agents use `list-runs-tool`.
  
- **`openapi.json`**, an OpenAPI 3.1 document of the operator API committed at the package root. Each operation's `operationId` is its route name. It is exported by `dedoc/scramble` (a development dependency only) from the Testbench workbench.
  
- **`@refactor-circus/impex-client`** (2.0.0) in `client/`: a typed TypeScript client generated from `openapi.json` with `openapi-typescript`. `createImpexClient({ baseUrl, ...})` wraps `openapi-fetch`'s `createClient<paths>`, and the `paths`, `components` and `operations` types are exported. It ships TypeScript source with no build step and is installed as a git dependency on the release tag (pnpm: `github:refactor-circus/impex#v2.0.0&path:/client`).
  
- **Ships its Atrium module.** The Vue sources of Impex's Atrium front end (pages, widgets, tabs, settings panel, search and live resolvers) moved from Atrium into `atrium/` and build with Atrium's Vite preset into the committed `dist/atrium/` (`atrium.js`, `chunks/`, `atrium.css`, `build.json`). `composer.json` declares it under `extra.atrium` (`key`, `integration`, `scripts`, `styles`); Atrium v2 discovers it and injects it into its page. Its pages and components compose Nuxt UI 4 and the SDK's `Atrium*` components (`UTable`, `UForm`, `AtriumPageHeader`, `AtriumState`), as Atrium's own do; a guard test fails on a raw `<table>`, `<button>`, `<input>`, `<select>`, `<textarea>`, `<details>` or `<a href>`.
  
- **Declares its Atrium integration in a manifest.** Impex's nav items, widgets, settings panel, search source, screens, `impex.atrium` feature and the `impex.run-link` hook (placed by `atrium.integrations.impex.run_link.screens`, by default on Showroom's `showroom.transfers` row actions) are a static JSON manifest, `atrium/src/integration.json`, built to `dist/atrium/integration.json` and named by `extra.atrium.integration`. Atrium no longer declares Impex's integration itself; there is still no Atrium PHP in Impex. It is JavaScript only, with no Composer dependency on Atrium. A Pest test checks the declared files exist and the build is fresh, and the CI `ui` job type-checks, tests, rebuilds and diffs it.
  
- **`composer client:generate`** regenerates `openapi.json`, `client/src/schema.d.ts` and `client/openapi.sha256` in that order; `composer openapi:generate` exports the document alone. A Pest test fails when `openapi.json` or its checksum is stale, and the CI `client` job regenerates everything, fails on any diff and type-checks the client.
  

### Removed

- `src/Atrium` (the plugin, screens, widgets, search source, settings panel, run link, `Badges`, `ScreenAccess`, `Screens` and `ScreenRegistrations`), `resources/views` and `lang/`.
- `ImpexSupportFeature`.
- The `impex.ui` and `impex.atrium` config sections (`impex.ui.enabled`, `impex.atrium.features`, `impex.atrium.show_all`, `impex.atrium.run_link.screens`).
- The `impex-views` and `impex-lang` publish tags, and the `@impexCan` Blade directive.
- `refactor-circus/atrium` from `suggest` and `conflict`, `refactor-circus/pennantplus` from `suggest`, and the Atrium plugin registration in `extra.atrium` (which now declares the front-end module only).
- `composer test:without-atrium`, `phpunit.without-atrium.xml` and the `without-atrium` CI lane. An arch test that no `RefactorCircus\Impex` class uses `RefactorCircus\Atrium` takes their place.

## [v0.1.0](https://github.com/Refactor-Circus/Impex/commits/v0.1.0) - 2026-10-30

### Upgrading: Atrium suggested, run link, History from Keen

- **Merge and deploy together.** This release ships with the grouped merge of Atrium, Keen, Showroom and Impex. Atrium's screen-extensions registry release removes the history components Impex used, Showroom drops its own inline run link, and Keen now provides History, so update all four together or the run link and History disappear in between.
- **Atrium moved from `require` to `suggest`.** Keystone is Impex's only suite dependency. An app that used the dashboard through Impex alone must now require Atrium itself: `composer require refactor-circus/atrium`. The minimum is the screen-extensions registry release, 0.1.0. `composer.json` has a `conflict` on `refactor-circus/atrium` `<0.1.0`, so `composer update` refuses an older Atrium instead of installing one Impex cannot render with. Without Atrium, Impex boots and serves its HTTP API and MCP server, and registers no `atrium.` routes.
- **History comes from Keen.** The `<x-atrium::audit-trail>` panels on the runs, run and message pages and the **Audit log** item in Impex's sidebar group are removed. Keen attaches History to every Atrium screen, Impex's included. Install `refactor-circus/keen` to keep History. Impex's JSON history route and `list-impex-history-tool` are unchanged.
- **New config key `impex.atrium.run_link.screens`.** Impex now owns the link from a run row on another package's Atrium screen to the run's page: one `impex.run-link` section per entry (screen key => slot name), defaulting to `['showroom.transfers' => 'row.actions']`, which replaces Showroom's inline link. It reads "Open run", with the flow name in its `aria-label`, and shows only for a saved run that the viewer may `view`, while Impex's Atrium plugin is authorized for the request and the `atrium.impex.runs.show` route exists. Set the key to `[]` to place the link nowhere.
- **Republish `config/impex.php`** (`php artisan vendor:publish --tag=impex-config --force`, then reapply your changes) to see the new `atrium.run_link.screens` key. A published config without it falls back to the shipped default; only an explicit `[]` registers nothing.
- **A malformed `run_link.screens` entry fails at boot in local and testing.** Each entry needs a non-empty string screen key and a non-empty string slot name. A malformed entry, or one Atrium rejects, throws `InvalidArgumentException` from `boot()` in the `local` and `testing` environments. In production it is reported once with `report()` and skipped, and the other entries still register.
- Every Impex Atrium screen declares itself to Atrium's screen registry (`impex.runs` ... `impex.subscription`) with the standard slots, so other packages can add tabs and sections. With nothing registered the pages are unchanged.

### Breaking

- Moved to the Refactor Circus organisation: the package is now `refactor-circus/impex` with the PHP namespace `RefactorCircus\Impex` (it was `jayi/impex` and `JayI\Impex`). Update `composer.json` requirements and `use` statements. Old class names are not kept as aliases, so stored values written under them - polymorphic `*_type` columns, audit subjects, Pennant feature names - need updating to the new names.
- **Actions take Data objects, not arrays.** Every Impex Action that took input takes a `final readonly` `{Action}Data` from its domain's `Data/` (on Keystone's `Data`): `CreateChannelData`, `UpdateChannelData`, `ListChannelsData`, `RunFlowData`, `ListMessagesData`, `AttachRunOwnerData`, `CancelRunData`, `ListRunsData`, `ListRunStepsData`, `SignalRunData`, `CreateSubscriberData`, `UpdateSubscriberData`, `ListSubscribersData`, `CreateSubscriptionData`, `UpdateSubscriptionData`, `UpdateSubscriptionSubjectsData`, `ListSubscriptionsData`, `ListDeliveriesData` and `ListSubscriptionEventsData`. Build one with `new` (`app(CreateSubscriberAction::class)->execute(new CreateSubscriberData(name: 'Acme'))`), or with `XData::from($input)` to validate untrusted input. The validation rules moved from the Actions' static `rules()` to the Data, and the Actions that took no input lost their empty `rules()`. The starting events that carried the input array (`ChannelCreatingActionEvent`, `FlowRunningActionEvent`, `RunsListingActionEvent`, `SubscriptionCreatingActionEvent` and the rest) carry the Data. Flow authoring and running — `Flow`, the DSL builders, `FlowArguments`, `Impex::run()` — are unchanged.
- **MCP answers are shaped like the JSON API's.** A tool answering with a record puts it under `data`, with any extra keys beside it (`secret` from `create-subscription-tool` and `rotate-channel-secret-tool`, `delivered` from `signal-run-tool`, which answers `data: null` when nothing was delivered). Cursor-paginated lists answer `meta` (`per_page`, `next_cursor`, `prev_cursor`) instead of a top-level `next_cursor`. `list-subscription-events-tool` keeps `data`, `cursor` and `has_more`.
- A guest calling the JSON API with `impex.authorization` on gets `401` instead of `403`; a signed-in user without the ability still gets `403`, and so does a subscriber refused another's subscription on the subscriber API.
- The history route and `list-impex-history-tool` exist only while Impex audits: refactor-circus/keen installed and the new `impex.audit.enabled` on. Without Keen the route answers `404` and the tool is not offered.

### Changed

- **Performance.** Detection claims touches oldest first from a new `(stream, touched_at)` index; the deadline sweep reads `(status, expires_at)` on runs and steps; run listings use new `(created_at, id)` and `(flow, created_at)` indexes (migration `2026_10_12_000001_add_impex_performance_indexes`). `impex:tick` checks each registered stream for pending work with indexed `exists` queries instead of a `DISTINCT` over every touch and event, so a stream that is no longer registered is not queued. Batch seeding inserts a chunk of items in one statement, reads back the inserted ids in one query and queues their jobs in one bulk push (`JobRouter::batchItems()`). A finished batch item settles the batch only when the counters say every item is done. A drive's replay no longer reads steps' `input`, `cursor` and `rollback`. Decoded artifact values are memoised per process by artifact id, up to the new `impex.artifacts.memo_bytes` (16 MB, least recently used out first; `PayloadStore::forget()` clears it, and `impex:prune` does), and a fan-out reads its finished branches' results only once none is pending. Fan-out marks a subscription pending only when it is unmarked or was marked more than five seconds ago; a delivery pass clears the mark only while nothing waits past its cursor. Pruning runs deletes their batch items and steps in slices before the runs. `Impex::run()` reads the flow override once; the subscriptions screen loads subscribers with the page; the run-status widget counts with one grouped query.
- **Holdings.** Who already has a subject — which decides `left_scope`, `entered_scope` and who hears of a removal — is kept in the new `impex_subscription_holdings` table (`impex.tables.subscription_holdings`) for filtered and listed subscriptions, instead of being read from the subjects' event history on every chunk. Its migration (`2026_10_12_000002_create_impex_subscription_holdings_table`) fills it from each existing filtered or listed subscription's history, and a subscription that took everything is filled the same way when given a filter or list. Holdings outlive event pruning, so a subscriber sent a subject before the retention window is still told when it leaves scope, and not sent it whole again when it re-enters.
- Every MCP tool that answers with structured content declares an `outputSchema()`, and every API resource extends Keystone's `JsonResource` and describes its fields in `schema()`. The list tools' `cursor` and `per_page` inputs come from Keystone's `Pagination` (`per_page` 1-200, default 25), as do their validation rules.
- Every Action that writes does so inside one database transaction, so a failure part-way leaves nothing behind and fires no finished event: the channel, run owner and subscriber actions, `UpdateSubscriptionAction` (the subscription and its endpoint channel together) and `UpdateSubscriptionSubjectsAction` (its inserts, deletes and selection change together) now join the actions that already did. `DeleteSubscriberAction` deletes the subscriber and all its subscriptions in one transaction.
- A missing record on an Impex route answers `{"message": "Not found."}` rather than Laravel's message naming the model class.
- New config key `impex.audit.enabled` (default `true`) keeps Impex out of the audit log while Keen is installed.

### Added

- **Configurable table names.** `impex.tables` names every table Impex creates, keyed by a short name (`'runs' => 'impex_runs'`); migrations, models, validation rules and the engine's claim, lease, batch, signal and fan-out queries all read it through `RefactorCircus\Impex\Support\Tables`. Rename before migrating; a published config that lists only some keeps the defaults for the rest.
  
- Every model has a policy registered from `impex.policies`, checked by an arch test. `Support\Policies\Policy::allowsOnParent()` asks the Gate about a parent model for a child policy (a user the Gate cannot act as is refused).
  
- **Faster, steadier delivery.** A subscription's next batch is read with two primary-key queries instead of one join: on MySQL the join could be planned from the events table, scanning every event after the cursor — every subscription's — for each batch of one, so a batch's cost grew with the whole stream. Fan-out's history lookup is split the same way. A delivered batch's record and cursor commit in one transaction, and a delivery lock that cannot be released is reported instead of failing a finished job.
  
- **Channel screens.** Create, change, rotate the secret of, and delete stored channels from Atrium; configured channels are shown read-only.
  
- **A paused flow is paused everywhere.** `Impex::run()` refuses a disabled flow from any trigger, not only the API; an inbound channel bound to one answers `503` with `Retry-After`.
  
- **Flow overrides route and default runs.** `impex_flows.queue` and `queue_connection` now apply to new runs (an inbound channel's own `queue` wins), and `defaults` fills the `handle()` parameters a caller left out, by name — a nightly sweep's batch size, say, retuned without a deploy.
  
- **Failed batch items back off** before their next attempt, as failed steps do.
  
- **Faster pruning.** Runs prune in bulk (their children cascade); artifacts prune a thousand at a time with one bulk file delete per disk. New indexes on `impex_run_steps.expires_at` and `impex_runs (status, finished_at)`.
  
- **A benchmark** in the workbench: `vendor/bin/testbench impex:bench`.
  
- **Job middleware from config.** `impex.jobs.middleware` gives Impex's queued jobs queue middleware by job class, with `*` for all of them: a middleware class, `[class, ...constructor arguments]`, or a `RefactorCircus\Impex\Contracts\JobMiddlewareFactory` that builds middleware for the job in hand (a `WithoutOverlapping` keyed by subscription, say).
  
- **Batch item leases are reclaimed.** `impex:tick` takes back items whose worker died mid-attempt once their lease lapses, counting the attempt, so an item that keeps killing its worker fails instead of blocking its batch. `ProcessBatchItem` implements Laravel's `Interruptible`: when the worker times it out (Laravel 13.34+, `pcntl`), it gives the item up at once rather than waiting for the lease.
  
- **Outbound channels.** Channels now go both ways and can be stored at runtime (`impex_channels`) as well as configured; a stored channel wins over a configured one of the same name. `Impex::send($channel, $message)` sends through a channel's transport — `http`, `mail`, `file`, or one registered with `Impex::transports()->extend()` — and returns a `Receipt`; a failed send is a failed receipt, not an exception. HTTP sends through a channel with a secret are signed (`StandardWebhooksSigner` by default, every secret signing during a rotation). Endpoints an outside party supplied are held to the `EndpointGuard`: https only, no private or reserved addresses, the request pinned to the address that was checked. Channel CRUD and secret rotation over the API (`/impex/channels`) and MCP.
  
- **Mail recording.** The `impex` mail transport wraps a real mailer and records every mail it sends, failures included; `impex.mail.record_unwrapped` records other mailers' mail from `MessageSent`.
  
- **Subscriptions.** Streams (`Impex::streams()`), subscribers, subscriptions, change detection, fan-out, batched signed push delivery with backoff and a circuit breaker, a cursor feed, full exports, and a subscriber API under `/impex/subscriber` authenticated by the application's OAuth middleware (`impex.routes.subscriber_middleware`). Snapshot streams are touched and diffed per topic; append streams publish discrete events. Operator API, MCP tools and an Atrium **Subscriptions** screen. `impex:tick` queues detection and due deliveries; `impex:prune` prunes subscription events (`retention.events_days`) and deliveries (`retention.deliveries_days`).
  
- `StandardWebhooksValidator` for inbound channels, and every secret in a channel's `credentials.secrets` accepted beside its `signing_secret`.
  
- Ledger rows keep a body's sha256 (`body_sha256`), its encoding, and the subscription delivery that sent it (`delivery_id`); `impex_messages` gains an index on `(channel, occurred_at)`.
  
- The package's section in Atrium's sidebar rail has its own icon (`arrows-right-left`) and a fixed place in the rail.
  

### Fixed

- **An append stream could stop for good.** Its events were tagged for fan-out outside the fan-out's transaction, so a fan-out that failed left them tagged and never fanned out, and every later pass found nothing to claim. A failed fan-out now hands its events straight back, and a tag older than `subscriptions.detection.lease_seconds` is claimable again (new `impex_events.claimed_at`), which also frees events wedged before this release.
- **`detection.concurrency` now parallelises.** Every shard selected the same chunk and all but one gave up with backlog left; shards now start a chunk apart and one that loses a chunk looks again past it. An append stream is fanned out by shard 0 alone, so its events stay in order.
- **Unique jobs are unique.** `DetectStream` and `DeliverSubscription` were dispatched through the bus, which does not take a unique job's lock, so every touch and every fan-out chunk queued another; they now take it, and hold it for `detection.lease_seconds` (five minutes for a delivery) so a lost job is replaced by `impex:tick`. `DriveRun` is now `ShouldBeUniqueUntilProcessing` by run, held for `limits.lock_seconds`: one waiting drive covers every request for one, and the dirty marker still covers a request mid-drive.
- Run listings (`ListRunsAction`, `RunQuery`) order by `created_at` then `id`, so cursor pages no longer skip or repeat runs started in the same second.

### Breaking

- Requires `laravel/framework` `^13.34`, for jobs being told when a worker times them out.
  
- The Channels nav item and screens follow `ChannelPolicy` (`viewAny`), like the other screens, instead of showing to anyone signed in. The bundled policy still allows everyone.
  
- `RunModel` prunes with `MassPrunable`: no model events fire for pruned runs.
  
- Channel classes move to a new `Channel` domain: `RefactorCircus\Impex\Domains\Message\{Contracts\ChannelProfile, Contracts\SignatureValidator, Data\ChannelConfig, Services\ChannelRegistry, Support\HmacSha256Validator, Support\ProcessEverything, Exceptions\UnknownChannelException, Actions\ListChannelsAction}` → `RefactorCircus\Impex\Domains\Channel\...`. The inbound receive controller is `Message\Http\Controllers\ReceiveMessageController`, and a configured channel's custom-path route is named `impex.channels.receive.{name}`. An outbound or disabled channel no longer receives (`404`).
  
- `GET /impex/channels` lists outbound channels too, with each one's `transport`, `status`, `body_policy` and `options`; filter with `?direction=inbound`.
  
- The ledger is written with a query-builder insert: `MessageModel` lifecycle events no longer fire for recorded messages (`MessageRecorded` still does). Bodies are kept whole in the new `body` column up to the artifact threshold instead of only as a 2KB preview, and the `MessageModel::body()` relation is renamed `bodyArtifact()`.
  
- Outbound HTTP through `Impex::http()` is recorded when it fails without a response too, with the request headers the channel names in `store_headers`.
  
- A run's idempotency key is unique per flow (`(flow, idempotency_key)`), not globally, and a concurrent duplicate returns the first run instead of failing.
  
- New tables: `impex_channels`, `impex_subscribers`, `impex_subscriptions`, `impex_subscription_subjects`, `impex_stream_touches`, `impex_subject_states`, `impex_events`, `impex_subscription_events`, `impex_deliveries`.
  
- Impex ships no stylesheet and no Blade components; Atrium owns them all. `resources/css/atrium.css` and its `Atrium::css()` registration are gone (every utility the screens use is in Atrium's stylesheet), the `<x-impex::status>` component is now the `impex::ui.partials.status-dot` partial (`@include('impex::ui.partials.status-dot', ['status' => $run->status])`), and the `impex::ui.partials.status` partial is replaced by `<x-atrium::flash />`. Republish `impex-views` if you customised them.
  
- `RefactorCircus\Impex\Atrium\ScreenAccess::allowsFor()` is gone: `allows($ability, $subject, $arguments = [], ?Request $request = null)` takes the request instead, and delegates to Atrium's shared `ScreenAccess::allows('impex', ...)` once operators are let through.
  
- Impex now stands on [refactor-circus/keystone](https://github.com/Refactor-Circus/Keystone), the shared runtime of the Refactor Circus suite, and its local copies are gone. `ImpexServiceProvider` extends `PackageServiceProvider` and registers Impex with the suite's `PackageRegistry` (key `impex`); policies, the MCP server, Cortex and the Atrium plugin are wired through its helpers, reading the same `impex.*` config keys as before. Old → new:
  
  - `RefactorCircus\Impex\Contracts\ActionStartingEvent`, `ActionFinishedEvent`, `ModelLifecycleEvent` → `RefactorCircus\Keystone\Contracts\...` (listen to these to hear every package of the suite)
  - `RefactorCircus\Impex\Support\Models\Concerns\DispatchesModelEvents` → `RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents`
  - `RefactorCircus\Impex\Http\Request` → `RefactorCircus\Keystone\Http\Requests\Request`
  - `RefactorCircus\Impex\Mcp\Request` → `RefactorCircus\Keystone\Mcp\Requests\Request` (calls now run inside the `mcp` surface)
  - `RefactorCircus\Impex\Mcp\Tool` → `RefactorCircus\Keystone\Mcp\Tool`
  - `RefactorCircus\Impex\Support\Authorizer` → `RefactorCircus\Keystone\Auth\Authorizer`, built with `Authorizer::for(app(PackageRegistry::class)->get('impex'))` rather than resolved from the container
  - `RefactorCircus\Impex\Cortex\CortexIntegration` → `RefactorCircus\Keystone\Cortex\CortexIntegration`, built with `CortexIntegration::for($package)`; agent tool calls are now marked with the `cortex` surface
  - `RefactorCircus\Impex\Support\ServiceProvider` → `RefactorCircus\Keystone\Support\ServiceProvider` (the inbound channel route group moves into `MessageServiceProvider`)
  - `ImpexServer` extends `RefactorCircus\Keystone\Mcp\Server`, which serves the Cortex instructions override; `ImpexException` extends `RefactorCircus\Keystone\Exceptions\PackageException`; `Support\Policies\Policy` extends `RefactorCircus\Keystone\Policies\Policy`.
  
- Every `ImpexException` thrown during an HTTP request now answers `409` with its message as JSON, as `CannotSignalTerminalRunException` already did. A disabled flow, for example, was a `500`.
  
- The package is reorganised into domain modules (`src/Domains/Run`, `Flow`, `Signal`, `Batch`, `Message`, `Artifact`), mirroring the mono application's layout. Classes move namespaces and the models gain a `Model` suffix (`Run` → `RunModel`, ...); there are no aliases for the old class names, so update imports, `impex.policies` keys and any `impex.channels` profile or validator classes. The flow DSL base classes (`Flow`, `ResumableAction`) and the builders move to `Domains\Flow\Support`, and the engine and its collaborators to `Domains\Run\Services` - rebind them by their new names. Config keys, route names and paths, MCP tool names, publish tags, views, translations, tables and model event class names are unchanged. Package-wide pieces keep their names: `ImpexServiceProvider`, the `Impex` class and facade, `ImpexPlugin`, `Badges`, the event contracts, `Http\Request`, `Mcp\Request`, `Mcp\Tool`, `Mcp\ImpexServer`, `ImpexException`, `Support\Locks`, `Testing\Flows`, `CortexIntegration` and `PruneCommand`. The queued jobs (`DriveRun`, `ExecuteStep`, `ProcessBatchItem`, `SeedBatch`) keep their `RefactorCircus\Impex\Jobs` names, so jobs already on a queue still run. Each model keeps its old class name as its morph alias, so values stored under it (a run owner's `owner_type`, an audit subject) still resolve, and `ImpexSupportFeature` keeps its Pennant stored name (`RefactorCircus\Impex\Features\ImpexSupportFeature`). The JSON API routes now load from each domain (`routes/impex.php` is gone). References to Atrium, Cortex and PennantPlus follow their domain-module renames. Old → new:
  
  - `RefactorCircus\Impex\Access\Authorizer` → `RefactorCircus\Impex\Support\Authorizer`
  - `RefactorCircus\Impex\Actions\AttachRunOwnerAction` → `RefactorCircus\Impex\Domains\Run\Actions\AttachRunOwnerAction`
  - `RefactorCircus\Impex\Actions\CancelRunAction` → `RefactorCircus\Impex\Domains\Run\Actions\CancelRunAction`
  - `RefactorCircus\Impex\Actions\DetachRunOwnerAction` → `RefactorCircus\Impex\Domains\Run\Actions\DetachRunOwnerAction`
  - `RefactorCircus\Impex\Actions\ListChannelsAction` → `RefactorCircus\Impex\Domains\Message\Actions\ListChannelsAction`
  - `RefactorCircus\Impex\Actions\ListFlowsAction` → `RefactorCircus\Impex\Domains\Flow\Actions\ListFlowsAction`
  - `RefactorCircus\Impex\Actions\ListMessagesAction` → `RefactorCircus\Impex\Domains\Message\Actions\ListMessagesAction`
  - `RefactorCircus\Impex\Actions\ListRunOwnersAction` → `RefactorCircus\Impex\Domains\Run\Actions\ListRunOwnersAction`
  - `RefactorCircus\Impex\Actions\ListRunStepsAction` → `RefactorCircus\Impex\Domains\Run\Actions\ListRunStepsAction`
  - `RefactorCircus\Impex\Actions\ListRunsAction` → `RefactorCircus\Impex\Domains\Run\Actions\ListRunsAction`
  - `RefactorCircus\Impex\Actions\RetryRunAction` → `RefactorCircus\Impex\Domains\Run\Actions\RetryRunAction`
  - `RefactorCircus\Impex\Actions\RunFlowAction` → `RefactorCircus\Impex\Domains\Flow\Actions\RunFlowAction`
  - `RefactorCircus\Impex\Actions\ShowMessageAction` → `RefactorCircus\Impex\Domains\Message\Actions\ShowMessageAction`
  - `RefactorCircus\Impex\Actions\ShowRunAction` → `RefactorCircus\Impex\Domains\Run\Actions\ShowRunAction`
  - `RefactorCircus\Impex\Actions\SignalRunAction` → `RefactorCircus\Impex\Domains\Signal\Actions\SignalRunAction`
  - `RefactorCircus\Impex\Channels\ChannelConfig` → `RefactorCircus\Impex\Domains\Message\Data\ChannelConfig`
  - `RefactorCircus\Impex\Channels\ChannelRegistry` → `RefactorCircus\Impex\Domains\Message\Services\ChannelRegistry`
  - `RefactorCircus\Impex\Channels\Profiles\ProcessEverything` → `RefactorCircus\Impex\Domains\Message\Support\ProcessEverything`
  - `RefactorCircus\Impex\Channels\Validators\HmacSha256Validator` → `RefactorCircus\Impex\Domains\Message\Support\HmacSha256Validator`
  - `RefactorCircus\Impex\Console\Commands\RunFlowCommand` → `RefactorCircus\Impex\Domains\Flow\Console\Commands\RunFlowCommand`
  - `RefactorCircus\Impex\Console\Commands\SignalCommand` → `RefactorCircus\Impex\Domains\Signal\Console\Commands\SignalCommand`
  - `RefactorCircus\Impex\Console\Commands\TickCommand` → `RefactorCircus\Impex\Domains\Run\Console\Commands\TickCommand`
  - `RefactorCircus\Impex\Console\FlowArguments` → `RefactorCircus\Impex\Domains\Flow\Support\FlowArguments`
  - `RefactorCircus\Impex\Contracts\BatchSource` → `RefactorCircus\Impex\Domains\Batch\Contracts\BatchSource`
  - `RefactorCircus\Impex\Contracts\ChannelProfile` → `RefactorCircus\Impex\Domains\Message\Contracts\ChannelProfile`
  - `RefactorCircus\Impex\Contracts\Resumable` → `RefactorCircus\Impex\Domains\Flow\Contracts\Resumable`
  - `RefactorCircus\Impex\Contracts\RollbackStrategy` → `RefactorCircus\Impex\Domains\Run\Contracts\RollbackStrategy`
  - `RefactorCircus\Impex\Contracts\SignatureValidator` → `RefactorCircus\Impex\Domains\Message\Contracts\SignatureValidator`
  - `RefactorCircus\Impex\Enums\ArtifactKind` → `RefactorCircus\Impex\Domains\Artifact\Enums\ArtifactKind`
  - `RefactorCircus\Impex\Enums\ChildClosePolicy` → `RefactorCircus\Impex\Domains\Run\Enums\ChildClosePolicy`
  - `RefactorCircus\Impex\Enums\Direction` → `RefactorCircus\Impex\Domains\Message\Enums\Direction`
  - `RefactorCircus\Impex\Enums\ParallelFailure` → `RefactorCircus\Impex\Domains\Run\Enums\ParallelFailure`
  - `RefactorCircus\Impex\Enums\RollbackFailure` → `RefactorCircus\Impex\Domains\Run\Enums\RollbackFailure`
  - `RefactorCircus\Impex\Enums\RunStatus` → `RefactorCircus\Impex\Domains\Run\Enums\RunStatus`
  - `RefactorCircus\Impex\Enums\RunTrigger` → `RefactorCircus\Impex\Domains\Run\Enums\RunTrigger`
  - `RefactorCircus\Impex\Enums\StepPhase` → `RefactorCircus\Impex\Domains\Run\Enums\StepPhase`
  - `RefactorCircus\Impex\Enums\StepStatus` → `RefactorCircus\Impex\Domains\Run\Enums\StepStatus`
  - `RefactorCircus\Impex\Enums\StepType` → `RefactorCircus\Impex\Domains\Run\Enums\StepType`
  - `RefactorCircus\Impex\Enums\TimerKind` → `RefactorCircus\Impex\Domains\Signal\Enums\TimerKind`
  - `RefactorCircus\Impex\Events\Action\ChannelsListedActionEvent` → `RefactorCircus\Impex\Domains\Message\Events\ChannelsListedActionEvent`
  - `RefactorCircus\Impex\Events\Action\ChannelsListingActionEvent` → `RefactorCircus\Impex\Domains\Message\Events\ChannelsListingActionEvent`
  - `RefactorCircus\Impex\Events\Action\FlowRanActionEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowRanActionEvent`
  - `RefactorCircus\Impex\Events\Action\FlowRunningActionEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowRunningActionEvent`
  - `RefactorCircus\Impex\Events\Action\FlowsListedActionEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowsListedActionEvent`
  - `RefactorCircus\Impex\Events\Action\FlowsListingActionEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowsListingActionEvent`
  - `RefactorCircus\Impex\Events\Action\MessageShowingActionEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageShowingActionEvent`
  - `RefactorCircus\Impex\Events\Action\MessageShownActionEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageShownActionEvent`
  - `RefactorCircus\Impex\Events\Action\MessagesListedActionEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessagesListedActionEvent`
  - `RefactorCircus\Impex\Events\Action\MessagesListingActionEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessagesListingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunCancelledActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunCancelledActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunCancellingActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunCancellingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunOwnerAttachedActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerAttachedActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunOwnerAttachingActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerAttachingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunOwnerDetachedActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerDetachedActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunOwnerDetachingActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerDetachingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunOwnersListedActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnersListedActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunOwnersListingActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnersListingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunRetriedActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunRetriedActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunRetryingActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunRetryingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunShowingActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunShowingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunShownActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunShownActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunSignalledActionEvent` → `RefactorCircus\Impex\Domains\Signal\Events\RunSignalledActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunSignallingActionEvent` → `RefactorCircus\Impex\Domains\Signal\Events\RunSignallingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunStepsListedActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepsListedActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunStepsListingActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepsListingActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunsListedActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunsListedActionEvent`
  - `RefactorCircus\Impex\Events\Action\RunsListingActionEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunsListingActionEvent`
  - `RefactorCircus\Impex\Events\MessageRecorded` → `RefactorCircus\Impex\Domains\Message\Events\MessageRecorded`
  - `RefactorCircus\Impex\Events\Model\ArtifactCreatedEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactCreatingEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactDeletedEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactDeletingEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactReplicatingEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactRetrievedEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactSavedEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactSavedEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactSavingEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactSavingEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactUpdatedEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\ArtifactUpdatingEvent` → `RefactorCircus\Impex\Domains\Artifact\Events\ArtifactUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchCreatedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchCreatingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchDeletedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchDeletingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemCreatedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemCreatingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemDeletedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemDeletingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemReplicatingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemRetrievedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemSavedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemSavedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemSavingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemSavingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemUpdatedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchItemUpdatingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchItemUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchReplicatingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchRetrievedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchSavedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchSavedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchSavingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchSavingEvent`
  - `RefactorCircus\Impex\Events\Model\BatchUpdatedEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\BatchUpdatingEvent` → `RefactorCircus\Impex\Domains\Batch\Events\BatchUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideCreatedEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideCreatingEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideDeletedEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideDeletingEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideReplicatingEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideRetrievedEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideSavedEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideSavedEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideSavingEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideSavingEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideUpdatedEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\FlowOverrideUpdatingEvent` → `RefactorCircus\Impex\Domains\Flow\Events\FlowOverrideUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\MessageCreatedEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\MessageCreatingEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\MessageDeletedEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\MessageDeletingEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\MessageReplicatingEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\MessageRetrievedEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\MessageSavedEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageSavedEvent`
  - `RefactorCircus\Impex\Events\Model\MessageSavingEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageSavingEvent`
  - `RefactorCircus\Impex\Events\Model\MessageUpdatedEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\MessageUpdatingEvent` → `RefactorCircus\Impex\Domains\Message\Events\MessageUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunCreatedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\RunCreatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunDeletedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\RunDeletingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerCreatedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerCreatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerDeletedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerDeletingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerReplicatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerRetrievedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerSavedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerSavedEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerSavingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerSavingEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerUpdatedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\RunOwnerUpdatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunOwnerUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunReplicatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunRetrievedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\RunSavedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunSavedEvent`
  - `RefactorCircus\Impex\Events\Model\RunSavingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunSavingEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepCreatedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepCreatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepDeletedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepDeletingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepReplicatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepRetrievedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepSavedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepSavedEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepSavingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepSavingEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepUpdatedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\RunStepUpdatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunStepUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\RunUpdatedEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\RunUpdatingEvent` → `RefactorCircus\Impex\Domains\Run\Events\RunUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\SignalCreatedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\SignalCreatingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\SignalDeletedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\SignalDeletingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\SignalReplicatingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\SignalRetrievedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\SignalSavedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalSavedEvent`
  - `RefactorCircus\Impex\Events\Model\SignalSavingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalSavingEvent`
  - `RefactorCircus\Impex\Events\Model\SignalUpdatedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\SignalUpdatingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\SignalUpdatingEvent`
  - `RefactorCircus\Impex\Events\Model\TimerCreatedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerCreatedEvent`
  - `RefactorCircus\Impex\Events\Model\TimerCreatingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerCreatingEvent`
  - `RefactorCircus\Impex\Events\Model\TimerDeletedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerDeletedEvent`
  - `RefactorCircus\Impex\Events\Model\TimerDeletingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerDeletingEvent`
  - `RefactorCircus\Impex\Events\Model\TimerReplicatingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerReplicatingEvent`
  - `RefactorCircus\Impex\Events\Model\TimerRetrievedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerRetrievedEvent`
  - `RefactorCircus\Impex\Events\Model\TimerSavedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerSavedEvent`
  - `RefactorCircus\Impex\Events\Model\TimerSavingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerSavingEvent`
  - `RefactorCircus\Impex\Events\Model\TimerUpdatedEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerUpdatedEvent`
  - `RefactorCircus\Impex\Events\Model\TimerUpdatingEvent` → `RefactorCircus\Impex\Domains\Signal\Events\TimerUpdatingEvent`
  - `RefactorCircus\Impex\Events\RunCompleted` → `RefactorCircus\Impex\Domains\Run\Events\RunCompleted`
  - `RefactorCircus\Impex\Events\RunFailed` → `RefactorCircus\Impex\Domains\Run\Events\RunFailed`
  - `RefactorCircus\Impex\Events\RunStarted` → `RefactorCircus\Impex\Domains\Run\Events\RunStarted`
  - `RefactorCircus\Impex\Events\StepCompleted` → `RefactorCircus\Impex\Domains\Run\Events\StepCompleted`
  - `RefactorCircus\Impex\Events\StepFailed` → `RefactorCircus\Impex\Domains\Run\Events\StepFailed`
  - `RefactorCircus\Impex\Exceptions\BatchFailedException` → `RefactorCircus\Impex\Domains\Batch\Exceptions\BatchFailedException`
  - `RefactorCircus\Impex\Exceptions\CannotSignalTerminalRunException` → `RefactorCircus\Impex\Domains\Signal\Exceptions\CannotSignalTerminalRunException`
  - `RefactorCircus\Impex\Exceptions\DeadlineExceededException` → `RefactorCircus\Impex\Domains\Run\Exceptions\DeadlineExceededException`
  - `RefactorCircus\Impex\Exceptions\DisabledFlowException` → `RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException`
  - `RefactorCircus\Impex\Exceptions\FanOutTooLargeException` → `RefactorCircus\Impex\Domains\Flow\Exceptions\FanOutTooLargeException`
  - `RefactorCircus\Impex\Exceptions\FlowCollisionException` → `RefactorCircus\Impex\Domains\Flow\Exceptions\FlowCollisionException`
  - `RefactorCircus\Impex\Exceptions\FlowVersionMismatchException` → `RefactorCircus\Impex\Domains\Flow\Exceptions\FlowVersionMismatchException`
  - `RefactorCircus\Impex\Exceptions\HistoryMismatchException` → `RefactorCircus\Impex\Domains\Run\Exceptions\HistoryMismatchException`
  - `RefactorCircus\Impex\Exceptions\PayloadException` → `RefactorCircus\Impex\Domains\Artifact\Exceptions\PayloadException`
  - `RefactorCircus\Impex\Exceptions\SignalTimeoutException` → `RefactorCircus\Impex\Domains\Signal\Exceptions\SignalTimeoutException`
  - `RefactorCircus\Impex\Exceptions\StalledStepException` → `RefactorCircus\Impex\Domains\Run\Exceptions\StalledStepException`
  - `RefactorCircus\Impex\Exceptions\StepFailedException` → `RefactorCircus\Impex\Domains\Run\Exceptions\StepFailedException`
  - `RefactorCircus\Impex\Exceptions\UnknownChannelException` → `RefactorCircus\Impex\Domains\Message\Exceptions\UnknownChannelException`
  - `RefactorCircus\Impex\Exceptions\UnknownFlowException` → `RefactorCircus\Impex\Domains\Flow\Exceptions\UnknownFlowException`
  - `RefactorCircus\Impex\Features\ImpexSupportFeature` → `RefactorCircus\Impex\Atrium\Features\ImpexSupportFeature`
  - `RefactorCircus\Impex\Flows\Builders\ActionBuilder` → `RefactorCircus\Impex\Domains\Flow\Support\ActionBuilder`
  - `RefactorCircus\Impex\Flows\Builders\BatchBuilder` → `RefactorCircus\Impex\Domains\Flow\Support\BatchBuilder`
  - `RefactorCircus\Impex\Flows\Builders\ChildBuilder` → `RefactorCircus\Impex\Domains\Flow\Support\ChildBuilder`
  - `RefactorCircus\Impex\Flows\Builders\FanOutBuilder` → `RefactorCircus\Impex\Domains\Flow\Support\FanOutBuilder`
  - `RefactorCircus\Impex\Flows\Builders\ParallelBuilder` → `RefactorCircus\Impex\Domains\Flow\Support\ParallelBuilder`
  - `RefactorCircus\Impex\Flows\Builders\SignalBuilder` → `RefactorCircus\Impex\Domains\Flow\Support\SignalBuilder`
  - `RefactorCircus\Impex\Flows\Builders\UnitBuilder` → `RefactorCircus\Impex\Domains\Flow\Support\UnitBuilder`
  - `RefactorCircus\Impex\Flows\Concerns\CanResume` → `RefactorCircus\Impex\Domains\Flow\Concerns\CanResume`
  - `RefactorCircus\Impex\Flows\Flow` → `RefactorCircus\Impex\Domains\Flow\Support\Flow`
  - `RefactorCircus\Impex\Flows\FlowRegistry` → `RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry`
  - `RefactorCircus\Impex\Flows\ResumableAction` → `RefactorCircus\Impex\Domains\Flow\Support\ResumableAction`
  - `RefactorCircus\Impex\Http\Controllers\ChannelController` → `RefactorCircus\Impex\Domains\Message\Http\Controllers\ChannelController`
  - `RefactorCircus\Impex\Http\Controllers\ChannelIndexController` → `RefactorCircus\Impex\Domains\Message\Http\Controllers\ChannelIndexController`
  - `RefactorCircus\Impex\Http\Controllers\FlowController` → `RefactorCircus\Impex\Domains\Flow\Http\Controllers\FlowController`
  - `RefactorCircus\Impex\Http\Controllers\MessageController` → `RefactorCircus\Impex\Domains\Message\Http\Controllers\MessageController`
  - `RefactorCircus\Impex\Http\Controllers\RunController` → `RefactorCircus\Impex\Domains\Run\Http\Controllers\RunController`
  - `RefactorCircus\Impex\Http\Controllers\RunOwnerController` → `RefactorCircus\Impex\Domains\Run\Http\Controllers\RunOwnerController`
  - `RefactorCircus\Impex\Http\Controllers\RunSignalController` → `RefactorCircus\Impex\Domains\Signal\Http\Controllers\RunSignalController`
  - `RefactorCircus\Impex\Http\Controllers\RunStepController` → `RefactorCircus\Impex\Domains\Run\Http\Controllers\RunStepController`
  - `RefactorCircus\Impex\Http\Requests\CancelRunRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\CancelRunRequest`
  - `RefactorCircus\Impex\Http\Requests\DeleteRunOwnerRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\DeleteRunOwnerRequest`
  - `RefactorCircus\Impex\Http\Requests\IndexChannelsRequest` → `RefactorCircus\Impex\Domains\Message\Http\Requests\IndexChannelsRequest`
  - `RefactorCircus\Impex\Http\Requests\IndexFlowsRequest` → `RefactorCircus\Impex\Domains\Flow\Http\Requests\IndexFlowsRequest`
  - `RefactorCircus\Impex\Http\Requests\IndexMessagesRequest` → `RefactorCircus\Impex\Domains\Message\Http\Requests\IndexMessagesRequest`
  - `RefactorCircus\Impex\Http\Requests\IndexRunOwnersRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\IndexRunOwnersRequest`
  - `RefactorCircus\Impex\Http\Requests\IndexRunStepsRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\IndexRunStepsRequest`
  - `RefactorCircus\Impex\Http\Requests\IndexRunsRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\IndexRunsRequest`
  - `RefactorCircus\Impex\Http\Requests\RetryRunRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\RetryRunRequest`
  - `RefactorCircus\Impex\Http\Requests\RunRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\RunRequest`
  - `RefactorCircus\Impex\Http\Requests\ShowMessageRequest` → `RefactorCircus\Impex\Domains\Message\Http\Requests\ShowMessageRequest`
  - `RefactorCircus\Impex\Http\Requests\ShowRunRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\ShowRunRequest`
  - `RefactorCircus\Impex\Http\Requests\StoreFlowRunRequest` → `RefactorCircus\Impex\Domains\Flow\Http\Requests\StoreFlowRunRequest`
  - `RefactorCircus\Impex\Http\Requests\StoreRunOwnerRequest` → `RefactorCircus\Impex\Domains\Run\Http\Requests\StoreRunOwnerRequest`
  - `RefactorCircus\Impex\Http\Requests\StoreRunSignalRequest` → `RefactorCircus\Impex\Domains\Signal\Http\Requests\StoreRunSignalRequest`
  - `RefactorCircus\Impex\Http\Resources\MessageResource` → `RefactorCircus\Impex\Domains\Message\Resources\MessageResource`
  - `RefactorCircus\Impex\Http\Resources\RunOwnerResource` → `RefactorCircus\Impex\Domains\Run\Resources\RunOwnerResource`
  - `RefactorCircus\Impex\Http\Resources\RunResource` → `RefactorCircus\Impex\Domains\Run\Resources\RunResource`
  - `RefactorCircus\Impex\Http\Resources\RunStepResource` → `RefactorCircus\Impex\Domains\Run\Resources\RunStepResource`
  - `RefactorCircus\Impex\Http\Resources\SignalResource` → `RefactorCircus\Impex\Domains\Signal\Resources\SignalResource`
  - `RefactorCircus\Impex\Http\Ui\ChannelUiController` → `RefactorCircus\Impex\Atrium\Http\Controllers\ChannelUiController`
  - `RefactorCircus\Impex\Http\Ui\Concerns\AuthorizesScreens` → `RefactorCircus\Impex\Atrium\Http\Controllers\Concerns\AuthorizesScreens`
  - `RefactorCircus\Impex\Http\Ui\FlowUiController` → `RefactorCircus\Impex\Atrium\Http\Controllers\FlowUiController`
  - `RefactorCircus\Impex\Http\Ui\MessageUiController` → `RefactorCircus\Impex\Atrium\Http\Controllers\MessageUiController`
  - `RefactorCircus\Impex\Http\Ui\RunUiController` → `RefactorCircus\Impex\Atrium\Http\Controllers\RunUiController`
  - `RefactorCircus\Impex\Http\Ui\ScreenAccess` → `RefactorCircus\Impex\Atrium\ScreenAccess`
  - `RefactorCircus\Impex\Mcp\Requests\AttachRunOwnerMcpRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\AttachRunOwnerMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\CancelRunMcpRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\CancelRunMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\DetachRunOwnerMcpRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\DetachRunOwnerMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\ListChannelsMcpRequest` → `RefactorCircus\Impex\Domains\Message\Mcp\Requests\ListChannelsMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\ListFlowsMcpRequest` → `RefactorCircus\Impex\Domains\Flow\Mcp\Requests\ListFlowsMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\ListMessagesMcpRequest` → `RefactorCircus\Impex\Domains\Message\Mcp\Requests\ListMessagesMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\ListRunOwnersMcpRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\ListRunOwnersMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\ListRunStepsMcpRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\ListRunStepsMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\ListRunsMcpRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\ListRunsMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\RetryRunMcpRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\RetryRunMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\RunFlowMcpRequest` → `RefactorCircus\Impex\Domains\Flow\Mcp\Requests\RunFlowMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\RunRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\RunRequest`
  - `RefactorCircus\Impex\Mcp\Requests\ShowMessageMcpRequest` → `RefactorCircus\Impex\Domains\Message\Mcp\Requests\ShowMessageMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\ShowRunMcpRequest` → `RefactorCircus\Impex\Domains\Run\Mcp\Requests\ShowRunMcpRequest`
  - `RefactorCircus\Impex\Mcp\Requests\SignalRunMcpRequest` → `RefactorCircus\Impex\Domains\Signal\Mcp\Requests\SignalRunMcpRequest`
  - `RefactorCircus\Impex\Mcp\Tools\AttachRunOwnerTool` → `RefactorCircus\Impex\Domains\Run\Mcp\Tools\AttachRunOwnerTool`
  - `RefactorCircus\Impex\Mcp\Tools\CancelRunTool` → `RefactorCircus\Impex\Domains\Run\Mcp\Tools\CancelRunTool`
  - `RefactorCircus\Impex\Mcp\Tools\DetachRunOwnerTool` → `RefactorCircus\Impex\Domains\Run\Mcp\Tools\DetachRunOwnerTool`
  - `RefactorCircus\Impex\Mcp\Tools\ListChannelsTool` → `RefactorCircus\Impex\Domains\Message\Mcp\Tools\ListChannelsTool`
  - `RefactorCircus\Impex\Mcp\Tools\ListFlowsTool` → `RefactorCircus\Impex\Domains\Flow\Mcp\Tools\ListFlowsTool`
  - `RefactorCircus\Impex\Mcp\Tools\ListMessagesTool` → `RefactorCircus\Impex\Domains\Message\Mcp\Tools\ListMessagesTool`
  - `RefactorCircus\Impex\Mcp\Tools\ListRunOwnersTool` → `RefactorCircus\Impex\Domains\Run\Mcp\Tools\ListRunOwnersTool`
  - `RefactorCircus\Impex\Mcp\Tools\ListRunStepsTool` → `RefactorCircus\Impex\Domains\Run\Mcp\Tools\ListRunStepsTool`
  - `RefactorCircus\Impex\Mcp\Tools\ListRunsTool` → `RefactorCircus\Impex\Domains\Run\Mcp\Tools\ListRunsTool`
  - `RefactorCircus\Impex\Mcp\Tools\RetryRunTool` → `RefactorCircus\Impex\Domains\Run\Mcp\Tools\RetryRunTool`
  - `RefactorCircus\Impex\Mcp\Tools\RunFlowTool` → `RefactorCircus\Impex\Domains\Flow\Mcp\Tools\RunFlowTool`
  - `RefactorCircus\Impex\Mcp\Tools\ShowMessageTool` → `RefactorCircus\Impex\Domains\Message\Mcp\Tools\ShowMessageTool`
  - `RefactorCircus\Impex\Mcp\Tools\ShowRunTool` → `RefactorCircus\Impex\Domains\Run\Mcp\Tools\ShowRunTool`
  - `RefactorCircus\Impex\Mcp\Tools\SignalRunTool` → `RefactorCircus\Impex\Domains\Signal\Mcp\Tools\SignalRunTool`
  - `RefactorCircus\Impex\Models\Artifact` → `RefactorCircus\Impex\Domains\Artifact\Models\ArtifactModel`
  - `RefactorCircus\Impex\Models\Batch` → `RefactorCircus\Impex\Domains\Batch\Models\BatchModel`
  - `RefactorCircus\Impex\Models\BatchItem` → `RefactorCircus\Impex\Domains\Batch\Models\BatchItemModel`
  - `RefactorCircus\Impex\Models\Concerns\DispatchesModelEvents` → `RefactorCircus\Impex\Support\Models\Concerns\DispatchesModelEvents`
  - `RefactorCircus\Impex\Models\FlowOverride` → `RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel`
  - `RefactorCircus\Impex\Models\Message` → `RefactorCircus\Impex\Domains\Message\Models\MessageModel`
  - `RefactorCircus\Impex\Models\Run` → `RefactorCircus\Impex\Domains\Run\Models\RunModel`
  - `RefactorCircus\Impex\Models\RunOwner` → `RefactorCircus\Impex\Domains\Run\Models\RunOwnerModel`
  - `RefactorCircus\Impex\Models\RunStep` → `RefactorCircus\Impex\Domains\Run\Models\RunStepModel`
  - `RefactorCircus\Impex\Models\Signal` → `RefactorCircus\Impex\Domains\Signal\Models\SignalModel`
  - `RefactorCircus\Impex\Models\Timer` → `RefactorCircus\Impex\Domains\Signal\Models\TimerModel`
  - `RefactorCircus\Impex\Policies\ArtifactPolicy` → `RefactorCircus\Impex\Domains\Artifact\Policies\ArtifactPolicy`
  - `RefactorCircus\Impex\Policies\BatchItemPolicy` → `RefactorCircus\Impex\Domains\Batch\Policies\BatchItemPolicy`
  - `RefactorCircus\Impex\Policies\BatchPolicy` → `RefactorCircus\Impex\Domains\Batch\Policies\BatchPolicy`
  - `RefactorCircus\Impex\Policies\FlowOverridePolicy` → `RefactorCircus\Impex\Domains\Flow\Policies\FlowOverridePolicy`
  - `RefactorCircus\Impex\Policies\MessagePolicy` → `RefactorCircus\Impex\Domains\Message\Policies\MessagePolicy`
  - `RefactorCircus\Impex\Policies\Policy` → `RefactorCircus\Impex\Support\Policies\Policy`
  - `RefactorCircus\Impex\Policies\RunOwnerPolicy` → `RefactorCircus\Impex\Domains\Run\Policies\RunOwnerPolicy`
  - `RefactorCircus\Impex\Policies\RunPolicy` → `RefactorCircus\Impex\Domains\Run\Policies\RunPolicy`
  - `RefactorCircus\Impex\Policies\RunStepPolicy` → `RefactorCircus\Impex\Domains\Run\Policies\RunStepPolicy`
  - `RefactorCircus\Impex\Policies\SignalPolicy` → `RefactorCircus\Impex\Domains\Signal\Policies\SignalPolicy`
  - `RefactorCircus\Impex\Policies\TimerPolicy` → `RefactorCircus\Impex\Domains\Signal\Policies\TimerPolicy`
  - `RefactorCircus\Impex\Runtime\BatchChunk` → `RefactorCircus\Impex\Domains\Batch\Data\BatchChunk`
  - `RefactorCircus\Impex\Runtime\BatchChunkItem` → `RefactorCircus\Impex\Domains\Batch\Data\BatchChunkItem`
  - `RefactorCircus\Impex\Runtime\BatchRunner` → `RefactorCircus\Impex\Domains\Batch\Services\BatchRunner`
  - `RefactorCircus\Impex\Runtime\Children` → `RefactorCircus\Impex\Domains\Run\Services\Children`
  - `RefactorCircus\Impex\Runtime\Context` → `RefactorCircus\Impex\Domains\Run\Support\Context`
  - `RefactorCircus\Impex\Runtime\Engine` → `RefactorCircus\Impex\Domains\Run\Services\Engine`
  - `RefactorCircus\Impex\Runtime\EngineOptions` → `RefactorCircus\Impex\Domains\Run\Services\EngineOptions`
  - `RefactorCircus\Impex\Runtime\Failure` → `RefactorCircus\Impex\Domains\Run\Support\Failure`
  - `RefactorCircus\Impex\Runtime\JobRouter` → `RefactorCircus\Impex\Domains\Run\Services\JobRouter`
  - `RefactorCircus\Impex\Runtime\Resume` → `RefactorCircus\Impex\Domains\Run\Data\Resume`
  - `RefactorCircus\Impex\Runtime\Rollbacks` → `RefactorCircus\Impex\Domains\Run\Services\Rollbacks`
  - `RefactorCircus\Impex\Runtime\RunHandle` → `RefactorCircus\Impex\Domains\Run\Support\RunHandle`
  - `RefactorCircus\Impex\Runtime\RunQuery` → `RefactorCircus\Impex\Domains\Run\Support\RunQuery`
  - `RefactorCircus\Impex\Runtime\StepDeadline` → `RefactorCircus\Impex\Domains\Run\Data\StepDeadline`
  - `RefactorCircus\Impex\Runtime\StepDescriptor` → `RefactorCircus\Impex\Domains\Run\Data\StepDescriptor`
  - `RefactorCircus\Impex\Runtime\StepWriter` → `RefactorCircus\Impex\Domains\Run\Services\StepWriter`
  - `RefactorCircus\Impex\Runtime\Suspended` → `RefactorCircus\Impex\Domains\Run\Support\Suspended`
  - `RefactorCircus\Impex\Runtime\SweepReport` → `RefactorCircus\Impex\Domains\Run\Data\SweepReport`
  - `RefactorCircus\Impex\Runtime\Sweeper` → `RefactorCircus\Impex\Domains\Run\Services\Sweeper`
  - `RefactorCircus\Impex\Runtime\Waits` → `RefactorCircus\Impex\Domains\Signal\Services\Waits`
  - `RefactorCircus\Impex\Support\MessageRecorder` → `RefactorCircus\Impex\Domains\Message\Services\MessageRecorder`
  - `RefactorCircus\Impex\Support\OutboundRecorder` → `RefactorCircus\Impex\Domains\Message\Services\OutboundRecorder`
  - `RefactorCircus\Impex\Support\PayloadStore` → `RefactorCircus\Impex\Domains\Artifact\Services\PayloadStore`
  

### Added

- With an audit log (refactor-circus/keen) installed, the run and message pages show that record's history and the runs page the whole of Impex's, through `<x-atrium::audit-trail source="impex" />`. Nothing renders without one; run steps stay out of it.
  
- The run, message and settings details use `x-atrium::description-list`.
  
- A test asserts `AtriumStyles::missingClasses()` and `inlineStyles()` are empty for Impex's views.
  
- `GET impex/history` (`impex.history.index`) and the `list-impex-history-tool` MCP tool list Impex's audit entries, newest first, once an audit log ([refactor-circus/keen](https://github.com/Refactor-Circus/Keen)) is installed. Until then the route answers `404` and the tool explains that none is installed.
  
- Atrium screens follow Atrium's screen conventions (needs Atrium f5eb488 or later): every action is an icon button (`<x-atrium::icon-button>`), run, step, flow and channel/message signature states are status dots (the `impex::ui.partials.status-dot` partial, with `data-status`), and every Impex nav item has a Heroicons icon. `Badges::forStatus()`, `forFlow()` and `forSignature()` decide every colour; `info` is kept for pending (`pending`, and a run `waiting` on a signal).
  
- The dashboard asks the same policies as the JSON API and MCP tools: nav items, widgets, search, cards and buttons are shown only when their action would be allowed, through `RefactorCircus\Impex\Http\Ui\ScreenAccess` and the `@impexCan` Blade conditional.
  
- `ImpexSupportFeature` (needs `refactor-circus/pennantplus`) and `impex.atrium.features`: turning the feature off globally hides Impex in Atrium and 404s its pages. Classes that are not installed are skipped.
  
- `impex.atrium.show_all` (default `false`): dashboard operators. `true` makes everyone past Atrium's gate an operator, a string names a Gate ability that does. On the Atrium screens only, an operator's lists, nav badge, widgets and search cover every run and message (including unowned scheduled and channel runs) and every Impex control is allowed to them; the JSON API and MCP tools are unaffected. `ScreenAccess::viewer()`, `operator()` and `allowsFor()` expose the decision.
  

### Changed

- Requires PHP 8.5 (was PHP 8.4), with dependency lower bounds raised to the latest releases (`laravel/framework` ^13.35, `orchestra/testbench` ^11.3, `pestphp/pest` ^5.3.1, `larastan/larastan` ^3.13).
- `ImpexPlugin::features()` uses Atrium's `featuresFromConfig('impex.atrium.features')`, and the plugin's `key()` and `label()` come from Atrium's base derivation (`impex`, `Impex`).
- With `impex.authorization` on, the Atrium screens now authorize every page and action against `impex.policies` (403 when refused), list and count only the runs the user owns (and their messages) as the API does, and make the user who starts a flow from the dashboard its owner. Previously every Atrium user could see and act on every run. Turn `impex.authorization` off, or register your own policies, for an operator dashboard.
- Status colours: running is now `primary` and pending/waiting `info`; inbound messages are `neutral` rather than `info`.

### Fixed

- `POST /impex/subscribers/{subscriber}/subscriptions` (the operator API) answered 404 for every subscriber: the route now binds the subscriber from its path.
  
- The channels screen read a `signed` key the action never returns, so every channel showed as unsigned; it now reads `verifies_signatures`.
  
- Cortex integration: when `refactor-circus/cortex` is installed, the MCP server registers with it as `impex` and every tool joins its tool registry (tagged `impex`), so agents can use them. Published instruction and tool description overrides are served to MCP clients and agents. Configured under `impex.cortex`; Cortex stays optional.
  
- `ImpexServer::TOOLS`, the server's tool catalog as a flat list.
  
- Model events: every model fires a class-based event for each Eloquent hook (`RunCreatingEvent`, `RunStepCreatedEvent`, ...), mapped by the `DispatchesModelEvents` trait.
  
- Action events: every action fires a start event before its work and a finish event after commit, on success (`FlowRunningActionEvent` / `FlowRanActionEvent`, ...).
  
- `ModelLifecycleEvent`, `ActionStartingEvent` and `ActionFinishedEvent` contracts, to listen to a whole family at once.
  
- Policies for every model (`RunPolicy`, `RunStepPolicy`, `RunOwnerPolicy`, `SignalPolicy`, `TimerPolicy`, `BatchPolicy`, `BatchItemPolicy`, `MessagePolicy`, `ArtifactPolicy`, `FlowOverridePolicy`), registered with the Gate from the new `impex.policies` config. A run's owners may do anything with it; child models defer to their run through the Gate, so replacing the run policy flows down.
  
- `impex.authorization` (on by default): every HTTP endpoint and MCP tool acts as the authenticated user, lists only the runs they own and those runs' messages, attaches them as `owner` of runs they start, and checks each call against the model's policy. Inbound channel endpoints stay signature-authenticated.
  
- `ListRunOwnersAction`, with `RunOwnersListingActionEvent` / `RunOwnersListedActionEvent`; the run-owner endpoint and tool now go through it.
  
- `ListRunsAction` and `ListMessagesAction` take an optional `$viewer`, and `RunFlowAction` an optional `$owner`; their action events carry them.
  
- Replay engine: deterministic `handle()` replay, lease-before-execute step
  claiming, rollback, `parallel()`, `sideEffect()`, signals and timers
  
- Resume protocol (`ResumableAction`) so a step can span more invocations than
  the platform's execution ceiling allows, checkpointing before it is killed
  
- `fanOut()` with a collection fingerprint, optional `keyBy()`, and a
  configurable cap; `batch()` for unbounded work, one history step whatever the
  item count
  
- Artifact offload for payloads above the inline threshold
  
- Flow registry with `impex_flows` runtime overrides for enable/disable and
  schedule
  
- Messages ledger with inbound channels (signature validation, profiles,
  idempotency) and an outbound HTTP recorder
  
- Polymorphic run owners, with no user/team/customer tables shipped
  
- HTTP API over the Action + `persist()` layering
  
- Commands: `impex:tick`, `impex:run`, `impex:prune`
  
- MCP server with fourteen tools at parity with the HTTP API, enforced by an
  arch test with a declared-exceptions list
  
- Vue 3 dashboard, prebuilt into `public/`, with session, token, oauth (PKCE)
  and custom auth modes
  
- Bundled Boost skill with determinism and serverless references
  
- Full documentation set under `docs/`
  
- Signal builder: `signal($name)->timeoutAfter()->default()->orFail()->wait()`
  
- `Impex::signalIfRunning()`, the `signalable()` scope, and `impex:signal`
  
- Child workflows: `child()` with `closePolicy()`, `detached()` and `withTags()`
  
- Versioning: a `VERSION` constant per flow, `$this->version()` to branch on it,
  and a guard that refuses a slug repointed at a different class
  
- Deadlines on runs and steps, enforced by `impex:tick`
  
- `Impex::runSync()`, and `wait: true` on the trigger endpoint and MCP tool
  
- `unit()` groups with `onRollbackFailure()` and `rollbackTogether()`
  
- `optionalAction()`
  
- `Impex::query()` with `handles()`, and `Impex::handle()`
  
- `RefactorCircus\Impex\Testing\Flows` assertion helpers
  

### Changed

- Requires `laravel/framework` instead of `illuminate/support`, since the package uses form requests, events, queues and jobs from the framework.
- Renamed the rollback vocabulary away from saga jargon: `saga()` is now
  `unit()`, `compensateWith()` is `undoWith()`, `CompensationFailure` is
  `RollbackFailure` (with `Halt` in place of `Stop`), the compensation phase is
  the rollback phase, and `RunStatus::Compensating` is `RollingBack`.
- Broke the engine into collaborators resolved from the container —
  `EngineOptions`, `JobRouter`, `StepWriter`, `Rollbacks`, `Children`, `Waits`
  and `Sweeper` — so an application can replace one without forking. `Engine`
  drops from 1,282 lines to ~720 and is now a facade over them.
- `RollbackStrategy` is a contract, so unwind order and policy are swappable.
- `impex:tick` is presentation only; the passes live in `Sweeper` and return a
  `SweepReport` you can call from a job or a health check.
- `EngineOptions` validates that `lease_seconds` exceeds `max_step_seconds`,
  which previously would have surfaced as a slow step running twice.

### Removed

- The TypeScript SDK (`sdk/`), its npm workspace and `sdk:generate`/`sdk:build` scripts, and the `dedoc/scramble` dev dependency that exported its OpenAPI spec.
- The scaffold's `impex:placeholder` command and placeholder translation file.
- The empty `impex-assets` publish tag: the dashboard's assets belong to Atrium (`atrium-assets`).
- The `impex.queue.after_commit` and `impex.artifacts.stream_threshold` config keys, which nothing read.

### Fixed

- `config/impex.php` now lists `limits.resume_margin_seconds`, `limits.max_resumptions` and `timers.enabled`, which the engine already read with those defaults.
  
- The MCP server instructions and docs name the tools as they are served (`run-flow-tool`, ...), behind `search_tools` / `execute_tools`.
  
- Signalling a finished run now throws `CannotSignalTerminalRunException`
  (409 over HTTP) instead of silently writing a row nothing would consume.
  
- A timed out signal wait is recorded as skipped rather than completed with
  null, so a genuine null payload is distinguishable from nobody answering.
  
- `expiresAt()` was recorded but never enforced, so a step deadline silently did
  nothing. Deadlines are now swept by `impex:tick`.
  
- `flow_version` was never written, so the divergence detection the docs
  described did not exist.
  
- `impex.limits.sync_seconds` was configuration with no code behind it.
  
- A failed rollback re-selected the same target on the next drive, looping
  the rollback forever. It now halts or skips according to the group's policy.
  
- Flow registry precedence no longer depends on boot order. Application config
  always wins over a package's runtime registration; previously whichever
  happened to be read first won.
  
- Two packages registering the same flow slug now raises
  `FlowCollisionException` instead of the second silently shadowing the first.
  
