# Upgrade Guide

## Unreleased: queued sends

Every outbound send is now queued, as inbound work already was. Copy the new migration into your application by its own name and run it. Do not publish `impex-migrations` again: that re-dates the migrations you have already run.

```bash
cp vendor/refactor-circus/impex/database/migrations/2026_12_30_000001_add_impex_queued_send_columns.php database/migrations/
php artisan migrate
```

Make sure a queue worker and the scheduled `impex:tick` are running, and check the following.

1. **`Impex::send()` no longer waits.** Its `Receipt` holds `messageId` and `runId` and means accepted. `successful`, `failed()`, `statusCode`, `durationMs`, `error` and `response` are gone. Remove code that threw on a failed receipt to have a step retried: the channel retries now (`retry`, default 5 tries over about 80 minutes). Where the work after a send depends on it having arrived, give the channel a `flow` that calls `$this->deliver()->run()` and put that work after it. Elsewhere read the message: `sent_at`, `status_code`, `error`, `failed()`.
2. **Sends inside a transaction** go out when it commits, and not at all when it rolls back. So does the first drive of `Impex::run()`.
3. **Sends from an action** may be repeated when the action is retried. Pass an `idempotencyKey`, unique to the piece of work: it is now honoured, so two different messages may no longer share one on a channel.
4. **Custom transports.** Implement `endpoint()` and return a `TransportResult`; stop recording.

   ```php
   // Before
   public function send(ChannelConfig $channel, OutboundMessage $message): Receipt
   {
       // send, then $this->recorder->record(...)
       return new Receipt(successful: $ok, messageId: $recorded->id, statusCode: $status, error: $error);
   }

   // After
   public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
   {
       return (string) $channel->option('url');   // as the ledger shows it: no secrets
   }

   public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
   {
       return $ok ? TransportResult::sent($status, $body) : TransportResult::failed($error, $status, $body);
   }
   ```

   A transport that recorded a scrubbed body no longer can: the body recorded is the one that is sent. Keep secrets in the channel's `credentials`, not in the message.
5. **`run_id` on inbound messages** moved to `started_run_id`; `$message->run` is now `$message->startedRun`. The migration moves existing rows, a thousand at a time. Update queries, reports and API clients that read it. `run_id` still names the run that caused a message.
6. **Ping** answers `202` with `message_id` and `run_id`.
7. **Outbound channels with a `flow`.** The key was ignored on them; it now starts that flow, which must call `$this->deliver()` for the message to be sent (or send it itself and call `Impex::report()`). Remove it if it was left there by accident.
8. **`Impex::retry()`** refuses a run that was rolled back. Start a new run instead.
9. **Published config.** Add `'retry' => ['tries' => 5, 'backoff' => [60, 300, 900, 3600]]` to `outbound` in a published `config/impex.php` to change it; without it the same values apply.
10. **The TypeScript client** and Atrium's message page have the new fields; update them together with the package.

## Upgrading to 4.0 from 3.x

Impex 4.0 requires `refactor-circus/keystone` `^4.0` and `refactor-circus/keen` `^4.0`. Upgrade them together: `composer require refactor-circus/impex:^4.0 refactor-circus/keen:^4.0 refactor-circus/keystone:^4.0` (and `refactor-circus/cortex:^4.0` if you use Cortex).

1. **Nothing to register.** Impex opts in to its own history: `GET impex/history` (`impex.history.index`) and `list-impex-history-tool` keep their names, now served behind `impex.keen.history.routes` and `impex.keen.history.mcp`, both `true` by default (`IMPEX_KEEN_HISTORY_ROUTES`, `IMPEX_KEEN_HISTORY_MCP`). Only the boolean `true` serves. Remove `routes`, `mcp` and `except` from a published `config/keen.php`; `keen.history.enabled` still switches every package's history off.
2. **Published config.** Add the `keen` section to a published `config/impex.php`, or republish it (`php artisan vendor:publish --tag=impex-config --force`). Without the section, nothing is served.
3. **Signed-in readers only.** Keen 4 refuses every guest read, whatever `impex.authorization.enabled` says, and a plain signed-in user reading one record's history needs `view` on it, `impex.audit.view`, Keen's `viewAuditLog` ability or `keen.entries.view`.
4. **Cortex agents.** Cortex 4 reads the tools Impex's server context really serves, so agents see `impex__list-impex-history-tool` while `impex.keen.history.mcp` is on.
5. **Re-run `php artisan route:cache`.**


## Upgrading to 3.0 from 2.x

Impex 3.0 builds on Keystone 3.0, Keen 3.0 and Cortex 3.0. Keystone keeps only generic helpers; Keen owns auditing and serves every package's history; Cortex offers every suite package to its agents on its own. Impex's history keeps its route, name, tool name and rule, now served by Keen, and nothing else in Impex's API changes.

### Applications

1. **Upgrade the suite in lockstep.** Impex 3.0 requires `refactor-circus/keystone` `^3.0` and `refactor-circus/keen` `^3.0`, so every suite package you use needs its release on Keystone 3 first. Upgrade them together: `composer require refactor-circus/impex:^3.0 refactor-circus/keen:^3.0 refactor-circus/keystone:^3.0` (and `refactor-circus/cortex:^3.0` if you use Cortex).
2. **Run Keen's migrations.** Keen is now a dependency, always installed with Impex, and records Impex's changes by default (`impex.audit.enabled`, `IMPEX_AUDIT_ENABLED`). Run `php artisan migrate` (Keen loads its own migrations; publish them with `php artisan vendor:publish --tag=keen-migrations` if you keep migrations in the application) before Impex's first action. If Keen was already installed under 2.x, its tables are there and Impex's existing history is kept. To keep Impex out of the audit log, set `impex.audit.enabled` to `false`.
3. **The history route and tool keep their names.** `GET impex/history` is still `impex.history.index`, behind `impex.routes.middleware`, and the MCP tool is still `list-impex-history-tool`; Keen serves both now. The rule is unchanged: a guest is refused, the whole history needs `impex.audit.view`, one record's history needs `view` on the record (`viewAny` on its class once it is deleted). Its `404` texts are Keen's: `Auditing is turned off for this package.` while `impex.audit.enabled` is off, `No audit log is available.` when reading the audit log is switched off. A client that matched the 2.x text (`No audit log is installed. ...`) matches the status instead. Re-run `php artisan route:cache` after upgrading. Keen's own `keen.history` config (`enabled`, `routes`, `mcp`, `except`) can serve less; see Keen's upgrade guide.
4. **References to `ListImpexHistoryTool` go.** `RefactorCircus\Impex\Mcp\Tools\ListImpexHistoryTool` is deleted and `ImpexServer::TOOLS` lists 37 tools (it listed 38). Keen adds `list-impex-history-tool` to Impex's server while Impex audits, so MCP clients need no change. Drop any import of the class, and compare tool lists in your tests against `ImpexServer::TOOLS`, without `Server::withoutHistory(ImpexServer::TOOLS)`, which Keystone 3 no longer has.
5. **`MessageReplayedActionEvent` is a Keen `Auditable`.** A listener or test that checked it against `RefactorCircus\Keystone\Audit\Contracts\Auditable` uses `RefactorCircus\Keen\Audit\Contracts\Auditable` instead. The other Keystone audit classes moved to Keen the same way; see Keen's upgrade guide.
6. **Cortex needs no setup.** Cortex 3 offers Impex to its agents on its own: its server, instructions, tool descriptions and tools, read from the `impex.cortex` config (`enabled`, `server`, `tools`, unchanged). Nothing is registered in your app, and Cortex is no longer suggested by Impex. Code that asked `CortexIntegration::for(...)` about Impex asks `Cortex::packages()->for('impex')` (same `active()`, `tools()`, `instructions()`, `description()`). Cortex 3 offers each tool to agents as `impex__{tool}` (`impex__list-runs-tool`): use that name in Cortex agent tool lists. `impex.cortex.tools`, published description overrides and Impex's MCP server keep the bare names. To keep Impex out of Cortex, set `impex.cortex.enabled` to `false` (`IMPEX_CORTEX_ENABLED=false`).

### Published config

A published `config/impex.php` needs no change: the `audit` and `cortex` sections keep their keys, env variables and defaults, and `impex.routes.middleware` still defaults to `['api', 'auth:api']`. Only the banners above those two sections were reworded; republish (`php artisan vendor:publish --tag=impex-config --force`) to get them.

### Stored data

No data upgrade. Impex's tables are unchanged, and Keen reads the audit entries Impex wrote under 2.x unchanged.
