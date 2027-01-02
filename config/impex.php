<?php

declare(strict_types=1);

use Laravel\Passport\Http\Middleware\CheckToken;
use RefactorCircus\Impex\Domains\Artifact\Models\ArtifactModel;
use RefactorCircus\Impex\Domains\Artifact\Policies\ArtifactPolicy;
use RefactorCircus\Impex\Domains\Batch\Models\BatchItemModel;
use RefactorCircus\Impex\Domains\Batch\Models\BatchModel;
use RefactorCircus\Impex\Domains\Batch\Policies\BatchItemPolicy;
use RefactorCircus\Impex\Domains\Batch\Policies\BatchPolicy;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelCreatedActionEvent;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelDeletedActionEvent;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelSecretRotatedActionEvent;
use RefactorCircus\Impex\Domains\Channel\Events\ChannelUpdatedActionEvent;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Impex\Domains\Channel\Policies\ChannelPolicy;
use RefactorCircus\Impex\Domains\Channel\Support\StandardWebhooksSigner;
use RefactorCircus\Impex\Domains\Flow\Events\FlowRanActionEvent;
use RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel;
use RefactorCircus\Impex\Domains\Flow\Policies\FlowOverridePolicy;
use RefactorCircus\Impex\Domains\Message\Events\MessageReplayedActionEvent;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Message\Policies\MessagePolicy;
use RefactorCircus\Impex\Domains\Run\Events\RunCancelledActionEvent;
use RefactorCircus\Impex\Domains\Run\Events\RunRetriedActionEvent;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Models\RunOwnerModel;
use RefactorCircus\Impex\Domains\Run\Models\RunStepModel;
use RefactorCircus\Impex\Domains\Run\Policies\RunOwnerPolicy;
use RefactorCircus\Impex\Domains\Run\Policies\RunPolicy;
use RefactorCircus\Impex\Domains\Run\Policies\RunStepPolicy;
use RefactorCircus\Impex\Domains\Signal\Models\SignalModel;
use RefactorCircus\Impex\Domains\Signal\Models\TimerModel;
use RefactorCircus\Impex\Domains\Signal\Policies\SignalPolicy;
use RefactorCircus\Impex\Domains\Signal\Policies\TimerPolicy;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberCreatedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberDeletedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriberUpdatedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionCreatedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionDeletedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionPingedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Events\SubscriptionUpdatedActionEvent;
use RefactorCircus\Impex\Domains\Subscription\Models\DeliveryModel;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriberModel;
use RefactorCircus\Impex\Domains\Subscription\Models\SubscriptionModel;
use RefactorCircus\Impex\Domains\Subscription\Policies\DeliveryPolicy;
use RefactorCircus\Impex\Domains\Subscription\Policies\SubscriberPolicy;
use RefactorCircus\Impex\Domains\Subscription\Policies\SubscriptionPolicy;
use RefactorCircus\Impex\Domains\Subscription\Support\OAuthClientResolver;

return [

    /*
    |--------------------------------------------------------------------------
    | Flows
    |--------------------------------------------------------------------------
    |
    | The flows this application can run, keyed by slug. Code is the source of
    | truth for which flows exist; the `impex_flows` table only holds runtime
    | overrides, so a flow can be paused or rescheduled from the dashboard
    | without a deploy. String keys set the slug; unkeyed entries derive
    | one from the class. Flows may also be registered at runtime via
    | Impex::flows()->register($slug, $class).
    |
    */

    'flows' => [
        // 'extract-products' => \App\Flows\ExtractProductsFlow::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Schedule
    |--------------------------------------------------------------------------
    |
    | Flows to run on a cron expression, keyed by slug. A schedule stored on the
    | flow's override row takes precedence over the value here.
    |
    */

    'schedule' => [
        // 'extract-products' => '0 * * * *',
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | Where the engine's jobs are dispatched. Leave null to use the application
    | default. Jobs carry identifiers only, never payloads, so a message can
    | never approach SQS's 256KB limit however large a run's data is.
    |
    */

    'queue' => [
        'connection' => null,
        'queue' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Middleware
    |--------------------------------------------------------------------------
    |
    | Queue middleware for Impex's own jobs, by job class; `*` applies to all
    | of them, before a class's own. Each entry is a middleware class, a list
    | of a class and its constructor arguments, or a JobMiddlewareFactory
    | that builds middleware for the job in hand. Read when a job runs.
    |
    | The jobs: DriveRun and ExecuteStep (runs), SeedBatch and
    | ProcessBatchItem (batches), DetectStream, DeliverSubscription and
    | ExportSubscription (subscriptions), all in RefactorCircus\Impex\Jobs.
    |
    |     \RefactorCircus\Impex\Jobs\DeliverSubscription::class => [
    |         [\Illuminate\Queue\Middleware\RateLimited::class, 'impex-deliveries'],
    |     ],
    |     '*' => [\App\Queue\TagWithTenant::class],
    |
    */

    'jobs' => [
        'middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | `max_step_seconds` should stay below the queue worker's timeout, which on
    | Vapor is capped at Lambda's 900-second ceiling. `lease_seconds` is how
    | long a claimed step is owned before another invocation may reclaim it:
    | set it above the longest step, or a slow step will be run twice.
    | `resume_margin_seconds` is the headroom before `max_step_seconds` at
    | which `shouldYield()` flips, and `max_resumptions` is how many times
    | one step may checkpoint before failing. `fan_out_max` bounds per-item
    | fan-out, because replay is O(history) per drive — use batch() above
    | it. `sync_seconds` caps how long a trigger may block when a caller
    | asks to wait for a result.
    |
    */

    'limits' => [
        'max_step_seconds' => 840,
        'resume_margin_seconds' => 30,
        'lease_seconds' => 900,
        'lock_seconds' => 120,
        'max_resumptions' => 10000,
        'fan_out_max' => 100,
        'sync_seconds' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Deadlines
    |--------------------------------------------------------------------------
    |
    | Default deadlines in seconds, applied when a run or step does not set its
    | own. Null means no deadline. Enforcement happens in `impex:tick`, not
    | in-process: a step that has handed control to an upstream call cannot
    | check a clock, and a killed invocation never gets the chance. A run
    | that passes its deadline roll backs; a step that passes its own
    | fails and unwinds the run like any other failure.
    |
    */

    'deadlines' => [
        'run' => null,
        'step' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Artifacts
    |--------------------------------------------------------------------------
    |
    | Any payload or result serializing above the inline threshold is written to
    | this disk and referenced by id, keeping both the queue message and the
    | database row small. Point `disk` at S3 on Vapor; Lambda has no
    | persistent local filesystem.
    |
    */

    'artifacts' => [
        'disk' => null,
        'path' => 'impex',
        'inline_threshold' => 65536,
        // How many bytes of decoded artifact values each process keeps, so a
        // replay reads a stored result from the disk once, not every drive.
        // Artifacts never change once written. Zero turns it off.
        'memo_bytes' => 16777216,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | The store backing run locks. Lambda shares no memory between invocations,
    | so this must be a shared store — DynamoDB or Redis on Vapor. Leave null
    | to use the application default.
    |
    */

    'cache' => [
        'store' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Timers
    |--------------------------------------------------------------------------
    |
    | SQS caps message delay at 15 minutes, so a workflow that waits longer than
    | `max_queue_delay` cannot be expressed as a delayed job. Longer waits are
    | written to `impex_timers` and swept by `impex:tick`. `claim_seconds`
    | is the sweep's lease: a timer claimed but never dispatched becomes
    | claimable again after it, rather than stranding forever. Set `enabled`
    | to false only if you schedule `impex:tick` yourself.
    |
    | The tick runs in the foreground unless `background` is true. On a
    | serverless scheduler (Vapor, Lambda) the platform freezes the invocation
    | once `schedule:run` returns, so a backgrounded tick stalls mid-sweep with
    | its overlap lock held. `overlap_minutes` is how long that lock lives: a
    | tick that is killed never releases it, and every tick until it expires is
    | skipped (Laravel's default is 24 hours), so it stays short.
    |
    */

    'timers' => [
        'enabled' => true,
        'background' => filter_var(env('IMPEX_TICK_IN_BACKGROUND', false), FILTER_VALIDATE_BOOLEAN),
        'overlap_minutes' => (int) env('IMPEX_TICK_OVERLAP_MINUTES', 5),
        'max_queue_delay' => 900,
        'claim_seconds' => 300,
        'batch' => 250,
    ],

    /*
    |--------------------------------------------------------------------------
    | Messages
    |--------------------------------------------------------------------------
    |
    | How much of a body is kept inline for the dashboard's list view. The full
    | body always lives on the artifact disk, so this is display only. Also
    | how large an outbound body is recorded whole, and whether and how
    | messages are replayed (`replay`, below).
    |
    */

    'messages' => [
        'preview_bytes' => 2048,

        /*
        | The largest outbound HTTP body recorded whole. A larger or
        | unrewindable one — a streamed feed — is recorded by size alone, so
        | recording never holds a whole feed in memory.
        */

        'max_recorded_bytes' => 16 * 1024 * 1024,

        /*
        | Replay. Replaying a message (`POST impex/messages/{message}/replay`,
        | the replay-message-tool) sends it through the path it took,
        | unchanged or with an edited body. Inbound, the body is fed to its
        | channel's flow and starts a new run; outbound, it is sent again
        | through its channel's transport, with the channel's signing and
        | endpoint guard. The original is never changed: the replay is a new
        | message linked to it, and its audit entry records a summary of the
        | edit, never the body. A message whose body was not kept cannot be
        | replayed.
        |
        | enabled:            On by default (IMPEX_MESSAGE_REPLAY_ENABLED).
        |                     Off refuses every replay with a 422.
        | editable_max_bytes: The largest body an editor loads
        |                     (`GET impex/messages/{message}/body`) and an
        |                     edited replay may carry
        |                     (IMPEX_MESSAGE_REPLAY_EDITABLE_MAX_BYTES). A
        |                     larger body can still be replayed unchanged.
        |
        | Who may replay is an ability, not a setting: `impex.messages.replay`
        | for failed messages, `impex.messages.replay-any` for any (no role
        | holds it by default: replaying a message that succeeded sends it
        | twice). Both routes sit behind `routes.middleware` (auth:api).
        */

        'replay' => [
            'enabled' => filter_var(env('IMPEX_MESSAGE_REPLAY_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'editable_max_bytes' => (int) env('IMPEX_MESSAGE_REPLAY_EDITABLE_MAX_BYTES', 1024 * 1024),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Outbound
    |--------------------------------------------------------------------------
    |
    | Defaults for sending through outbound channels. A channel's own options
    | win. `signer` signs the body of every HTTP send through a channel that
    | has a secret; the default follows the Standard Webhooks specification.
    |
    | `guard` refuses endpoints that resolve to private or reserved addresses
    | for channels someone outside the application supplied, such as a
    | subscriber's webhook URL, so a delivery cannot be turned into a request
    | from inside your network. Leave it on outside tests. `allow_insecure`
    | permits plain http:// for those endpoints.
    |
    */

    'outbound' => [
        'timeout' => 10,
        'connect_timeout' => 3,
        'signer' => StandardWebhooksSigner::class,
        'guard' => true,
        'allow_insecure' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Channel Registry
    |--------------------------------------------------------------------------
    |
    | Stored channels are read from the database at most once per window in
    | each process. A change made in a process shows there at once, and in
    | other processes once their copy ages out.
    |
    */

    'channel_registry' => [
        'cache_seconds' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Artifacts must never expire before the rows referencing them, or a failed
    | run loses the payloads you would open it to read. Keep this value at or
    | above the longest of the others.
    |
    */

    'retention' => [
        'completed_runs_days' => 90,
        'failed_runs_days' => 365,
        'messages_days' => 90,
        'artifacts_days' => 365,

        /*
        | Subscription events are kept this long whether or not they were
        | delivered, so a subscriber can replay or catch up on the feed
        | within the window and no further. Deliveries record each attempt.
        */

        'events_days' => 30,
        'deliveries_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The table each of Impex's records is stored in. Set these before running
    | the migrations: the migrations, models, validation rules and the
    | engine's own claim, lease and fan-out queries all read them. Keys left
    | out keep their default.
    |
    */

    'tables' => [
        'artifacts' => 'impex_artifacts',
        'runs' => 'impex_runs',
        'run_steps' => 'impex_run_steps',
        'run_owners' => 'impex_run_owners',
        'signals' => 'impex_signals',
        'timers' => 'impex_timers',
        'messages' => 'impex_messages',
        'flows' => 'impex_flows',
        'batches' => 'impex_batches',
        'batch_items' => 'impex_batch_items',
        'channels' => 'impex_channels',
        'subscribers' => 'impex_subscribers',
        'subscriptions' => 'impex_subscriptions',
        'subscription_subjects' => 'impex_subscription_subjects',
        'stream_touches' => 'impex_stream_touches',
        'subject_states' => 'impex_subject_states',
        'events' => 'impex_events',
        'subscription_events' => 'impex_subscription_events',
        'subscription_holdings' => 'impex_subscription_holdings',
        'deliveries' => 'impex_deliveries',
    ],

    /*
    |--------------------------------------------------------------------------
    | Streams
    |--------------------------------------------------------------------------
    |
    | Sources of change that subscribers can follow, such as products or
    | orders: classes implementing the Stream contract. Packages may also
    | register their own with Impex::streams()->register().
    |
    */

    'streams' => [
        // \App\Streams\OrderStream::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Subscriptions
    |--------------------------------------------------------------------------
    |
    | How changes reach subscribers. A touched subject is compared with how it
    | looked last time, in chunks of `detection.chunk`, by
    | `detection.concurrency` workers at once. Each subscription then gets up
    | to `delivery.batch` events per request, one request in flight at a
    | time. A failure backs off from `backoff.base` seconds doubling to
    | `backoff.max`; `breaker_threshold` failures in a row switch the
    | subscription off until it is resumed.
    |
    | Detection and delivery queue separately, so a big import cannot hold
    | up deliveries behind it. Null uses `queue` above.
    |
    */

    'subscriptions' => [
        'queue' => [
            'detect' => ['connection' => null, 'queue' => null],
            'deliver' => ['connection' => null, 'queue' => null],
        ],
        'detection' => [
            'chunk' => 1000,
            'concurrency' => 1,
            'lease_seconds' => 300,
            'time_budget' => 50,
        ],
        'delivery' => [
            'batch' => 100,
            'time_budget' => 50,
            'gzip' => false,
            'breaker_threshold' => 20,
            'backoff' => [
                'base' => 10,
                'max' => 3600,
                'jitter' => true,
            ],
        ],
        'feed' => [
            'max_limit' => 1000,
        ],
        'exports' => [
            'disk' => null,
            'path' => 'impex/exports',
        ],
        'default_format' => 'slice',
        // What the ledger keeps of a subscription's deliveries. Every batch is
        // recorded with its hash either way, and can be rebuilt from its
        // events; keeping all of them at scale is a lot of storage.
        'body_policy' => 'failures',
        // How subscriptions are cached between detection chunks.
        'cache_seconds' => 30,
        // Maps an authenticated subscriber-API request to its subscriber.
        'resolver' => OAuthClientResolver::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Channels
    |--------------------------------------------------------------------------
    |
    | The named boundaries traffic crosses, in either direction. Everything
    | the application sends or receives goes through one and is recorded in
    | the ledger against its name. Channels can also be stored at runtime —
    | a subscriber's webhook endpoint, say — through the API, MCP or the
    | dashboard; a stored channel of the same name wins over one here.
    |
    | Every channel carries JSON only. Inbound: validates a signature, refuses
    | a non-JSON content type (415) or a body that does not parse (422),
    | applies a profile, records the request and starts the flow bound to it.
    | Outbound: `transport` is http, mail, file, or one registered with
    | Impex::transports()->extend(), and `options` configure it; a payload
    | that is not JSON is refused before it leaves. A mail channel's
    | `options.handler` (a MailHandler) builds the mail from the payload. `body_policy` is which bodies the ledger keeps
    | (all, failures, none); sizes and hashes are always kept.
    |
    */

    'channels' => [
        // 'supplier-feed' => [
        //     'direction' => 'inbound',
        //     'signing_secret' => env('IMPEX_SUPPLIER_SECRET'),
        //     'signature_header' => 'X-Signature',
        //     'flow' => 'extract-products',
        //     'store_headers' => ['content-type'],
        // ],
        // 'carrier-api' => [
        //     'direction' => 'outbound',
        //     'transport' => 'http',
        //     'options' => ['url' => 'https://api.carrier.test/rates', 'timeout' => 5],
        //     'body_policy' => 'failures',
        // ],
        // 'ops-mail' => [
        //     'direction' => 'outbound',
        //     'transport' => 'mail',
        //     'options' => ['to' => 'ops@example.com', 'handler' => \App\Mail\OpsMailHandler::class],
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP API Routes
    |--------------------------------------------------------------------------
    |
    | The JSON API (`impex.*`) is served under `prefix` behind `middleware`.
    | It triggers and cancels workflows and exposes the ledger of every
    | payload that has crossed the application boundary. It is described by
    | `openapi.json` at the package root and the
    | `@refactor-circus/impex-client` TypeScript package.
    |
    | enabled:    Serve the routes. On by default (IMPEX_ROUTES_ENABLED).
    | prefix:     The URL prefix (`impex`).
    | middleware: The route middleware. It runs behind Laravel Passport's
    |             `auth:api` by default, so install Passport (`php artisan
    |             passport:install`, the `api` guard on the `passport` driver
    |             in config/auth.php, `HasApiTokens` on the user model). A page
    |             running Passport's CreateFreshApiToken signs its calls in
    |             with the `laravel_token` cookie; scripts send a Passport
    |             access token. To keep another guard, replace `auth:api`
    |             (`['api', 'auth:sanctum']`), but always keep an
    |             authentication middleware here: without one anyone who
    |             reaches the routes can run workflows and read the ledger.
    |
    | channel_middleware: The separate stack for the inbound channel receive
    |             endpoints. Those authenticate per request with the channel's
    |             signing secret rather than with an operator token, so the
    |             operator middleware above would lock out the upstreams they
    |             exist to receive. Add a throttle of your own: it is an
    |             unauthenticated-by-token surface, and only the application
    |             knows what limiter and budget it wants.
    |
    | subscriber_middleware: The subscriber API, under `{prefix}/subscriber`,
    |             where vendors and partners manage their own subscriptions
    |             and read their feed. The subscriber is found by the OAuth
    |             client the request's token names, so the token must be
    |             verified here first. By default Passport's CheckToken
    |             validates the bearer token, a client-credentials token or a
    |             user token alike. Replace it with your own OAuth middleware,
    |             such as ['api', 'auth:api'] for user tokens alone, but never
    |             leave the stack without one: ['api'] alone lets anyone claim
    |             any client.
    |
    */

    'routes' => [
        'enabled' => filter_var(env('IMPEX_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'impex',
        'middleware' => ['api', 'auth:api'],
        'channel_middleware' => ['api'],
        'subscriber_middleware' => ['api', CheckToken::class],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP
    |--------------------------------------------------------------------------
    |
    | Impex's MCP server exposes the same operations as the JSON API: both
    | surfaces call one Action, so they cannot drift. It triggers and cancels
    | workflows and reads every recorded payload.
    |
    | web:   Serve it over HTTP at `route`, behind `middleware`. On by default
    |        (IMPEX_MCP_WEB_ENABLED). It runs behind Passport's `auth:api`, as
    |        the JSON API; replace it to keep another guard, but always keep
    |        an authentication middleware here.
    | local: Serve it over stdio as `php artisan mcp:start impex` (`handle`).
    |        On only while APP_ENV is `local` (IMPEX_MCP_LOCAL_ENABLED).
    |
    */

    'mcp' => [
        'web' => [
            'enabled' => filter_var(env('IMPEX_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/impex',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => filter_var(env('IMPEX_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
            'handle' => 'impex',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | enabled: On (the default, IMPEX_AUTHORIZATION_ENABLED), the JSON API and
    |          the MCP tools act as the signed-in user and check the policies
    |          below: callers list only the runs they own (and those runs'
    |          messages) unless they hold the ability to view every one, and
    |          own the runs they start. Off, every signed-in caller passes
    |          Impex's ability checks and may do everything; the route
    |          middleware still authenticates them. This is a security
    |          setting: leave it on in production. The inbound channel
    |          endpoints are never user-authorized: they authenticate with
    |          the channel's signature.
    |
    | `policies` is the policy the Gate uses for each model. By default a
    | run's owners may do anything with it, and whoever created a channel or
    | subscriber may manage it; everyone else needs the matching `impex.*`
    | ability (see the README's Permissions table), asked through the
    | installed role store or, without one, your Gate. Steps, owners,
    | signals, timers, batches, messages and artifacts follow their run, and
    | subscriptions and deliveries their subscriber, through the Gate. Point
    | a model at your own class to replace its policy.
    |
    */

    'authorization' => [
        'enabled' => filter_var(env('IMPEX_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'policies' => [
        RunModel::class => RunPolicy::class,
        RunStepModel::class => RunStepPolicy::class,
        RunOwnerModel::class => RunOwnerPolicy::class,
        SignalModel::class => SignalPolicy::class,
        TimerModel::class => TimerPolicy::class,
        BatchModel::class => BatchPolicy::class,
        BatchItemModel::class => BatchItemPolicy::class,
        MessageModel::class => MessagePolicy::class,
        ChannelModel::class => ChannelPolicy::class,
        SubscriberModel::class => SubscriberPolicy::class,
        SubscriptionModel::class => SubscriptionPolicy::class,
        DeliveryModel::class => DeliveryPolicy::class,
        ArtifactModel::class => ArtifactPolicy::class,
        FlowOverrideModel::class => FlowOverridePolicy::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Auditing
    |--------------------------------------------------------------------------
    |
    | Impex keeps no audit log of its own: Keen records Impex's changes
    | (refactor-circus/keen 4, which Impex requires) and serves their history
    | where Impex asks it to, as the `GET /impex/history` route
    | (`impex.history.index`, behind `routes.middleware`) and the
    | `list-impex-history-tool` MCP tool. The whole history needs the
    | `impex.audit.view` ability, one record's `view` on that record, and
    | every read a signed-in user.
    |
    | audit.enabled:         On by default (IMPEX_AUDIT_ENABLED). Off keeps
    |                        Impex out of the audit log: Keen records nothing
    |                        of Impex's, the history route answers 404 and the
    |                        history tool is not offered.
    | keen.history.routes:   Serve the history route in Impex's API group. On
    |                        by default (IMPEX_KEEN_HISTORY_ROUTES): the API
    |                        is for signed-in staff. Read when routes load,
    |                        so `route:cache` freezes it. Only the boolean
    |                        `true` serves.
    | keen.history.mcp:      Offer the history tool on Impex's MCP server. On
    |                        by default (IMPEX_KEEN_HISTORY_MCP). Only the
    |                        boolean `true` offers it. Keen's own
    |                        `keen.history.enabled` switches both off for
    |                        every package.
    |
    | With Laravel Pennant, `audit.enabled` is only the starting value of the
    | `impex.keen` flag, which then decides, for everyone.
    |
    */

    'audit' => [
        'enabled' => filter_var(env('IMPEX_AUDIT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'keen' => [
        'history' => [
            'routes' => filter_var(env('IMPEX_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
            'mcp' => filter_var(env('IMPEX_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Spotlight
    |--------------------------------------------------------------------------
    |
    | refactor-circus/spotlight, the suite's analytics, tracks these events
    | for signed-in users when it is installed. Without it, nothing reads
    | this section.
    |
    | enabled: On by default (IMPEX_SPOTLIGHT_ENABLED). With Laravel Pennant
    |          this is only the starting value of `impex.spotlight`.
    | events:  The events to track, by class, and the name of each in your
    |          analytics. Each stores the keys of its models and its enums,
    |          numbers and booleans, never text. Remove a line to stop
    |          tracking it, or add any other event of Impex's, such as a
    |          failed one (`...FailedActionEvent`). `spotlight.events` in
    |          Spotlight's own config wins over this list.
    |
    */

    'spotlight' => [
        'enabled' => filter_var(env('IMPEX_SPOTLIGHT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'events' => [
            FlowRanActionEvent::class => 'Flow Ran',
            RunCancelledActionEvent::class => 'Run Cancelled',
            RunRetriedActionEvent::class => 'Run Retried',
            MessageReplayedActionEvent::class => 'Message Replayed',
            ChannelCreatedActionEvent::class => 'Impex Channel Created',
            ChannelUpdatedActionEvent::class => 'Impex Channel Updated',
            ChannelDeletedActionEvent::class => 'Impex Channel Deleted',
            ChannelSecretRotatedActionEvent::class => 'Channel Secret Rotated',
            SubscriberCreatedActionEvent::class => 'Subscriber Created',
            SubscriberUpdatedActionEvent::class => 'Subscriber Updated',
            SubscriberDeletedActionEvent::class => 'Subscriber Deleted',
            SubscriptionCreatedActionEvent::class => 'Subscription Created',
            SubscriptionUpdatedActionEvent::class => 'Subscription Updated',
            SubscriptionDeletedActionEvent::class => 'Subscription Deleted',
            SubscriptionPingedActionEvent::class => 'Subscription Pinged',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cortex
    |--------------------------------------------------------------------------
    |
    | Cortex offers Impex to its agents on its own once refactor-circus/cortex
    | is installed; Impex needs no setup for it. Cortex registers the MCP
    | server, so its instructions can be overridden, and its tools join
    | Cortex's registry, so Cortex agents can run and inspect workflows.
    |
    | enabled: Offer Impex to Cortex. On by default (IMPEX_CORTEX_ENABLED);
    |          off keeps Impex out of Cortex.
    | server:  The MCP server whose tools are offered.
    | tools:   Limits which tools are offered (null offers all), such as
    |          ['list-runs-tool', 'show-run-tool'].
    |
    */

    'cortex' => [
        'enabled' => filter_var(env('IMPEX_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'server' => 'impex',
        'tools' => null,
    ],

];
