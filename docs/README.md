# Impex documentation

`refactor-circus/impex` — a Laravel workflow engine and the application's I/O gateway:
every payload in or out goes through a named channel and lands in one ledger,
and subscribers follow your data's changes through signed, batched
subscriptions. Built for Vapor.

Impex stands alone: any Laravel application can use every part of it, and
domain packages such as refactor-circus/showroom build on it by registering streams.

It is operated through a JSON API, described by `openapi.json` and the
`@refactor-circus/impex-client` TypeScript package, and an MCP server. It ships
no UI; the optional one is Atrium 2.1, which calls the API through that client.

## Guides

| | |
|---|---|
| [Installation](01-installation.md) | Install, publish, schedule, and the Vapor checklist |
| [Flows and actions](02-flows.md) | Writing a workflow, the full DSL reference |
| [Determinism](03-determinism.md) | The replay contract, and what breaks it |
| [Rollback](04-rollback.md) | Rollback, policies, and what it cannot undo |
| [Signals and timers](05-signals-timers.md) | Waiting for humans and for the clock |
| [Scale](06-scale.md) | `fanOut`, `batch`, and resumable actions |
| [The ledger](07-ledger.md) | Every crossing recorded: inbound channels, outbound sends, bodies |
| [Ownership](08-ownership.md) | Polymorphic owners and scoping |
| [HTTP API](09-api.md) | Every endpoint, with requests and responses; `openapi.json` and the TypeScript client |
| [MCP](10-mcp.md) | Every tool, and how parity is enforced |
| [Dashboard](11-dashboard.md) | The optional Atrium 2.1 UI and the endpoints it reads |
| [Extending](12-extending.md) | Registering flows from a package, contracts, events |
| [Configuration](13-configuration.md) | Every config key |
| [Schema](14-schema.md) | Every table and column |
| [Testing](15-testing.md) | Testing flows in a host application |
| [Child workflows](16-children.md) | Running a flow from a flow, and close policies |
| [Versioning](17-versioning.md) | Branching old runs down old code, and deadlines |
| [Channels and transports](18-channels.md) | Ways in and out, `Impex::send()`, flows, retries, signing, the endpoint guard, mail |
| [Subscriptions](19-subscriptions.md) | Streams, subscribers, push delivery, the feed, exports |

## The shape of it in one page

```php
use RefactorCircus\Impex\Domains\Flow\Support\Flow;

final class ExtractProductsFlow extends Flow
{
    public function handle(string $query, int $limit = 50): array
    {
        $hits = $this->action(SearchProducts::class, $query, $limit)->run();

        [$pricing, $inventory] = $this->parallel()
            ->action(FetchPricing::class, $hits)
            ->action(FetchInventory::class, $hits)
            ->run();

        $this->action(WriteToPim::class, $hits, $pricing, $inventory)
            ->undoWith(RollbackPimWrite::class, $hits)
            ->run();

        return ['products' => count($hits)];
    }
}
```

```php
Impex::run('extract-products', ['drill bits', 50], idempotencyKey: $requestId);
```

Four things are true of that flow and worth holding onto:

1. **`handle()` runs many times.** It is replayed from the top on every drive.
   Each action runs once. See [Determinism](03-determinism.md).
2. **Nothing runs inline.** `Impex::run()` returns a pending run; the work is
   queued.
3. **No invocation is long-lived.** One step per job, so a run may live for days
   while no single execution approaches the platform's ceiling.
4. **Every step is recorded**, so the run survives worker restarts and
   at-least-once queue delivery without repeating side effects.
