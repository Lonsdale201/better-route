# better-route

<p align="center">
  <a href="https://lonsdale201.github.io/better-docs/docs/better-route/getting-started/installation"><img alt="Documentation" src="https://img.shields.io/badge/Docs-Better%20Route-27AE60?style=for-the-badge&logo=readthedocs&logoColor=white&labelColor=2C3E50"></a>
  <a href="https://packagist.org/packages/better-route/better-route"><img alt="Packagist version" src="https://img.shields.io/packagist/v/better-route/better-route?style=for-the-badge&logo=packagist&logoColor=white&label=Packagist&labelColor=2C3E50&color=F28D1A"></a>
  <a href="https://github.com/Lonsdale201/better-route/releases/latest"><img alt="Download latest release" src="https://img.shields.io/github/v/release/Lonsdale201/better-route?style=for-the-badge&logo=github&logoColor=white&label=Download&labelColor=2C3E50&color=1F6FEB"></a>
  <a href="https://hub.xerj.org/contributors/Lonsdale201"><img alt="XERJ Corpus Hub contributor" src="https://img.shields.io/badge/XERJ%20Corpus%20Hub-Contributor-7C3AED?style=for-the-badge&labelColor=11120F"></a>
</p>

<p align="center">
  <a href="https://github.com/Lonsdale201/better-route/actions/workflows/ci.yml"><img alt="CI" src="https://img.shields.io/github/actions/workflow/status/Lonsdale201/better-route/ci.yml?branch=main&label=CI&logo=githubactions&logoColor=white"></a>
  <a href="https://packagist.org/packages/better-route/better-route"><img alt="PHP version" src="https://img.shields.io/packagist/dependency-v/better-route/better-route/php?logo=php&logoColor=white&color=777BB4"></a>
  <a href="https://packagist.org/packages/better-route/better-route/stats"><img alt="Packagist installs" src="https://img.shields.io/packagist/dt/better-route/better-route?label=installs&logo=packagist&logoColor=white&color=F28D1A"></a>
  <a href="https://github.com/Lonsdale201/better-route/releases"><img alt="Release downloads" src="https://img.shields.io/github/downloads/Lonsdale201/better-route/total?label=release%20downloads&logo=github&color=1F6FEB"></a>
  <a href="https://github.com/Lonsdale201/better-route"><img alt="GitHub stars" src="https://img.shields.io/github/stars/Lonsdale201/better-route?logo=github&label=stars&color=E3B341"></a>
  <a href="LICENSE"><img alt="License" src="https://img.shields.io/packagist/l/better-route/better-route?color=blue"></a>
</p>

A thin PHP 8.3+ REST routing and resource library for WordPress.

Built for headless and integration-heavy projects where you want a stable, versioned API contract on top of WP.

Version 2.2 requires PHP 8.3+. The [1.1.3 security maintenance release](https://github.com/Lonsdale201/better-route/releases/tag/v1.1.3) retains PHP 8.1 compatibility and includes the URL-bound ownership fix from 2.0. Static analysis uses WordPress 6.9 and WooCommerce 10.9 stubs. WooCommerce is optional. CI tests PHP 8.3–8.5. WordPress 6.9.4 / WooCommerce 10.9.4 and WordPress 7.2 / WooCommerce 11.3.1 run Store API, merchant service, Analytics and wire-schema checks with HPOS and CPT.

## What It Gives You

- Fluent REST router on top of `register_rest_route()`
- Middleware pipeline (`global -> group -> route`)
- Explicit `OPTIONS` route support and a WordPress CORS bridge for preflight endpoints
- Resource DSL for:
  - CPT-backed endpoints
  - custom table-backed endpoints
- Strict query contract (unknown params -> `400`)
- Payload schema + field-level write policy for Resource writes
- Unified error payload with `requestId`
- Built-in auth bridge middlewares:
  - JWT/Bearer
  - RS256/ES256 JWKS verifier
  - HMAC request signatures
  - cookie + nonce
  - application password
- Write safety middlewares:
  - idempotency key
  - single-use token consume
  - optimistic lock (`If-Match` / version)
- Network hardening:
  - trusted-proxy IP resolution
  - CIDR allowlist middleware
- Read safety/caching helpers:
  - ETag / `If-None-Match`
  - identity-aware cache and rate-limit keys
- Observability baseline:
  - audit event schema
  - metrics middleware
  - Prometheus-friendly sink

## Install

Published on [Packagist](https://packagist.org/packages/better-route/better-route) — install with Composer:

```bash
composer require "better-route/better-route:^2.2"
composer show better-route/better-route
composer check-platform-reqs --no-dev
```

Only add a VCS repository (pointing at this GitHub repo) if you need to track an unreleased branch or a fork. For local development you can still use a path repository + symlink.

Use Composer to check the installed version. In the 2.2.0 release, the legacy
`BetterRoute\Support\Version::VERSION` constant still reports `1.1.1`.

The examples assume your WordPress plugin or application has loaded Composer's
`vendor/autoload.php`. Read the [migration guide](MIGRATING.md) when upgrading an
existing integration, including the 2.1 to 2.2 change to order line-item metadata.
Public, portable consumer skills are available in
[wp-agent-skills/better-route](https://github.com/Lonsdale201/wp-agent-skills/tree/main/better-route).

## Quick Start

```php
use BetterRoute\Router\Router;

add_action('rest_api_init', function () {
    $router = Router::make('better-route', 'v1');
    $router
        ->get('/ping', fn () => ['pong' => true])
        ->publicRoute()
        ->meta(['operationId' => 'ping', 'tags' => ['System']]);

    $router->register();
});
```

Every raw Router route, including `GET` and `OPTIONS`, denies by default. Explicitly
call `->permission(...)`, `->protectedByMiddleware()`, or `->publicRoute()`.

WordPress validates and sanitizes registered REST `args` before
`permission_callback` runs. Keep `->args()` callbacks cheap and side-effect free.
Use handler-level validation or Resource `writeSchema()` for expensive payload
checks that must happen after authorization.

## Router + Middleware Example

Configure `JWT_SECRET` from your trusted HS256 issuer before using this example.
Each endpoint requires its own token scope.

```php
use BetterRoute\Router\Router;
use BetterRoute\Middleware\Jwt\JwtAuthMiddleware;
use BetterRoute\Middleware\Jwt\Hs256JwtVerifier;
use BetterRoute\Middleware\Auth\WpClaimsUserMapper;

add_action('rest_api_init', function () {
    $jwt = new Hs256JwtVerifier(
        secret: $_ENV['JWT_SECRET'],
        expectedIssuer: 'https://auth.example.com',
        expectedAudience: 'better-route'
    );

    $router = Router::make('better-route', 'v1');
    $mapper = new WpClaimsUserMapper();
    $router->group('/secure', static function (Router $r) use ($jwt, $mapper): void {
        $r->get('/me', fn () => ['ok' => true])
            ->middleware([new JwtAuthMiddleware($jwt, ['profile:read'], $mapper)])
            ->protectedByMiddleware('bearerAuth')
            ->meta(['operationId' => 'secureMe', 'tags' => ['Auth']]);

        $r->post('/articles', fn () => ['created' => true])
            ->middleware([new JwtAuthMiddleware($jwt, ['content:write'], $mapper)])
            ->protectedByMiddleware('bearerAuth')
            ->meta(['operationId' => 'secureCreateArticle', 'tags' => ['Auth']]);
    });

    $router->register();
});
```

### Per-endpoint response processing (WordPress 7.2+)

Use `dataProcessing()` to configure WordPress response processing for a single
HTTP method on a route. Add this to your router before calling `register()`. Omit it to keep WordPress defaults. Pass a boolean for
all three features, or set individual boolean options:

```php
$router->get('/status', static fn (): array => ['ok' => true])
    ->publicRoute()
    ->dataProcessing(['links' => false]);
```

`fields` controls core's `_fields` filtering, `embed` controls `_embed`, and
`links` controls serialization of response links. Disabling links also disables
embedding. Partial settings inherit the remaining core options. A later call
on the same handler replaces its settings. On earlier WordPress versions the
dispatcher uses the existing core behavior. Return only data the caller may
read, including when field filtering is disabled.

## Resource DSL Examples

### CPT Resource

```php
use BetterRoute\Resource\Resource;

add_action('rest_api_init', function () {
    Resource::make('articles')
        ->restNamespace('better-route/v1')
        ->sourceCpt('post')
        ->allow(['list', 'get', 'create', 'update', 'delete'])
        ->fields(['id', 'title', 'slug', 'excerpt', 'content', 'date', 'status', 'author'])
        ->filters(['status', 'author', 'after', 'before'])
        ->filterSchema([
            'status' => ['type' => 'enum', 'values' => ['publish', 'draft', 'private']],
            'author' => 'int',
            'after' => 'date',
            'before' => 'date',
        ])
        ->sort(['date', 'id'])
        ->policy([
            'permissions' => [
                'list' => true,
                'get' => true,
                'create' => 'edit_posts',
                'update' => 'edit_posts',
                'delete' => 'delete_posts',
            ],
        ])
        ->fieldPolicy([
            'status' => ['write' => 'publish_posts'],
            'author' => ['write' => 'edit_others_posts'],
        ])
        ->writeSchema([
            'title' => ['type' => 'string', 'required' => true, 'minLength' => 3, 'sanitize' => 'text'],
            'status' => ['type' => 'enum', 'values' => ['draft', 'publish']],
            'author' => ['type' => 'int', 'min' => 1],
        ])
        ->deleteMode('trash')
        ->maxPerPage(100)
        ->maxOffset(5000)
        ->register();
});
```

An arbitrary `cptVisibilityPolicy()` callback is evaluated item by item. To keep
`total` and pagination truthful, the Resource layer scans all matching repository
pages before slicing the visible result. For large datasets, express visibility as
a query-level CPT filter/repository condition instead of a per-item callback.

### Custom Table Resource

This example assumes the application has created the site-prefixed `ai_raw_articles`
table with the primary key and columns listed below.

```php
use BetterRoute\Resource\Resource;
use BetterRoute\Resource\ResourcePolicy;

add_action('rest_api_init', function () {
    Resource::make('raw-articles')
        ->restNamespace('better-route/v1')
        ->sourceTable('ai_raw_articles', 'id')
        ->allow(['list', 'get', 'create', 'update', 'delete'])
        ->fields(['id', 'source', 'title', 'lang', 'published', 'version', 'created_at', 'updated_at'])
        ->filters(['source', 'lang', 'published'])
        ->filterSchema([
            'source' => 'string',
            'lang' => 'string',
            'published' => 'bool',
        ])
        ->policy(ResourcePolicy::adminOnly())
        ->writeSchema([
            'title' => ['type' => 'string', 'required' => true, 'sanitize' => 'text'],
            'published' => ['type' => 'bool'],
            'lang' => ['type' => 'enum', 'values' => ['hu', 'en']],
        ])
        ->sort(['created_at', 'id'])
        ->maxPerPage(100)
        ->maxOffset(5000)
        ->register();
});
```

## Built-in Middlewares

### Auth bridge

- `BetterRoute\Middleware\Jwt\JwtAuthMiddleware`
- `BetterRoute\Middleware\Jwt\Rs256JwksJwtVerifier`
- `BetterRoute\Middleware\Jwt\HttpJwksProvider`
- `BetterRoute\Middleware\Jwt\StaticJwksProvider`
- `BetterRoute\Middleware\Auth\BearerTokenAuthMiddleware`
- `BetterRoute\Middleware\Auth\HmacSignatureMiddleware`
- `BetterRoute\Middleware\Auth\ArrayHmacSecretProvider`
- `BetterRoute\Middleware\Auth\CookieNonceAuthMiddleware`
- `BetterRoute\Middleware\Auth\ApplicationPasswordAuthMiddleware`
- `BetterRoute\Middleware\Auth\WpClaimsUserMapper`
- `BetterRoute\Middleware\Auth\OwnershipGuardMiddleware`

### Write safety

- `BetterRoute\Middleware\Write\IdempotencyMiddleware`
- `BetterRoute\Middleware\Write\WpdbIdempotencyStore`
- `BetterRoute\Middleware\Write\AtomicIdempotencyMiddleware`
- `BetterRoute\Middleware\Write\ArrayAtomicIdempotencyStore`
- `BetterRoute\Middleware\Write\WpdbAtomicIdempotencyStore`
- `BetterRoute\Middleware\Write\SingleUseTokenMiddleware`
- `BetterRoute\Middleware\Write\ArraySingleUseTokenStore`
- `BetterRoute\Middleware\Write\WpdbSingleUseTokenStore`
- `BetterRoute\Middleware\Write\WpCacheSingleUseTokenStore`
- `BetterRoute\Middleware\Write\OptimisticLockMiddleware`
- `BetterRoute\Middleware\Write\WpdbOptimisticLockCriticalSection`
- `BetterRoute\Http\ConflictException` (`409`)
- `BetterRoute\Http\PreconditionFailedException` (`412`)
- `BetterRoute\Http\PreconditionRequiredException` (`428`)

`AtomicIdempotencyMiddleware` keeps a failed reservation until its TTL expires by
default, preventing an uncertain side effect from being executed again. The wpdb
store uses a per-reservation lease token, creates/migrates its table through
`installSchema()`, and never deserializes arbitrary classes. `ArrayAtomicIdempotencyStore`
is for tests only.

The default optimistic-lock critical section serializes cooperating writes for the
same lock key with a MySQL advisory lock when an expected version is supplied. Writers outside this protocol can still race; use the same
lock or enforce the version in a storage-level conditional `UPDATE` when external
writers modify the same record.

### Public-client API hardening

- `BetterRoute\Middleware\Cors\CorsMiddleware`
- `BetterRoute\Middleware\Cors\CorsPolicy`

Attach a `CorsMiddleware` instance before declaring routes that inherit it from a
router or group. For a route-specific policy, attach the instance to the route
builder before `Router::register()`. The WordPress bridge handles
preflight before the route callback and replaces WordPress core CORS headers for
matched endpoints. GET and POST on the same path can use different policies.
On WordPress 7.2+, the final allowed methods are the intersection of the
endpoint policy and the methods WordPress sends after `rest_allowed_cors_methods`.
An empty intersection omits that header. Earlier WordPress releases use the endpoint policy. Origins,
methods, and header names are validated against response-header injection.

### Cache / conditional reads

- `BetterRoute\Middleware\Cache\CachingMiddleware`
- `BetterRoute\Middleware\Cache\ETagMiddleware`

For protected responses, run authentication and access checks before a cache lookup.
A cache hit returns the stored response immediately.

### Rate limiting

- `BetterRoute\Middleware\RateLimit\RateLimitMiddleware`
- `BetterRoute\Middleware\RateLimit\TransientRateLimiter`
- `BetterRoute\Middleware\RateLimit\WpObjectCacheRateLimiter`
- `BetterRoute\Http\ClientIpResolver`
- `BetterRoute\Middleware\Network\TrustedProxyClientIpResolver`
- `BetterRoute\Middleware\Network\IpAllowlistMiddleware`

`WpObjectCacheRateLimiter` requires a persistent external object cache with atomic
`wp_cache_incr()`. `TransientRateLimiter` uses a MySQL advisory lock in its default
WordPress configuration. Neither silently falls back to a racy read/modify/write.

### Support

- `BetterRoute\Support\Crypto`
- `BetterRoute\Support\CryptoEncoding`
- `BetterRoute\Http\OAuthErrorNormalizer`

### Observability

- `BetterRoute\Middleware\Audit\AuditMiddleware`
- `BetterRoute\Middleware\Audit\AuditEnricherMiddleware`
- `BetterRoute\Middleware\Observability\MetricsMiddleware`
- `BetterRoute\Observability\AuditEventFactory`
- `BetterRoute\Observability\PrometheusMetricSink`

`PrometheusMetricSink` and `InMemoryMetricSink` are process/request-local collectors;
export or replace them with a persistent backend for cross-request totals. Audit and
metric sink failures are best-effort and never change the API response.

## OpenAPI 3.1

Export route/resource contracts as OpenAPI 3.1 JSON and optionally expose the document
as a protected REST endpoint. CI validates serialized documents and representative DTOs,
including native WooCommerce responses, against their schemas. The runtime library
has no validator dependency.

Applications supply custom handler schemas and actual authentication schemes. Named
WordPress captures (including balanced nested groups) become path parameters; regex
outside captures that cannot be represented as literal OpenAPI paths is rejected.
Exclude such routes with `meta.openapi.include = false`.

### Manual export from contracts

This example describes a public ping and an admin status endpoint. The admin
route checks the WordPress capability at runtime. Its OpenAPI metadata describes
Application Password authentication over HTTPS for API clients.

```php
use BetterRoute\OpenApi\OpenApiExporter;
use BetterRoute\Router\Router;

$router = Router::make('myapp', 'v1');
$router->get('/ping', static fn (): array => ['pong' => true])
    ->publicRoute()
    ->meta(['operationId' => 'ping']);
$router->get('/admin/status', static fn (): array => ['ok' => true])
    ->permission(static fn (): bool => current_user_can('manage_options'))
    ->meta(['operationId' => 'adminStatus', 'security' => [['applicationPassword' => []]]]);

$options = [
    'title' => 'My application API',
    'version' => '1.0.0', // Version of this application's API.
    'serverUrl' => '/wp-json',
    'strictSchemas' => true,
    'securitySchemes' => [
        'applicationPassword' => ['type' => 'http', 'scheme' => 'basic'],
    ],
];
$document = (new OpenApiExporter())->export($router->contracts(true), $options);
```

For a combined document, collect your routers and registered Resource instances
with `OpenApiRouteRegistrar::contractsFromSources()`. Supply the schemas referenced
by your Resources in `components.schemas`. For Woo merchant contracts, include
`BetterRoute::wooOpenApiComponents()`.

### Register `openapi.json` endpoint

Reuse the router and options above. When serving the document on demand, omit the
eager `$document = ...` export and register the endpoint in the same plugin file:

```php
use BetterRoute\OpenApi\OpenApiRouteRegistrar;

add_action('rest_api_init', static function () use ($router, $options): void {
    $router->register();
    OpenApiRouteRegistrar::register(
        restNamespace: 'myapp/v1',
        contractsProvider: static fn (): array => $router->contracts(true),
        options: $options
    );
});
```

Result endpoint: `GET /wp-json/myapp/v1/openapi.json` (requires `manage_options` by default).

Executable route `args` are exported automatically as path/query parameters;
explicit `meta.parameters` entries override derived entries with the same name and
location. Resource create/update responses are `{ "data": ... }` envelopes, so
strict component sets should provide `<Resource>Response` in addition to
`<Resource>`, `<Resource>Input`, and `<Resource>ListResponse`.

Use `strictSchemas => true` before release. It checks local JSON-pointer references,
including nested schemas and reusable components. Compatibility mode (the default)
still inserts placeholders for missing direct schema-component references; it does
not establish that application schemas are complete. External references and JSON
Schema anchors are not fetched/resolved by the runtime checks. Validate the final
application document with a full OpenAPI 3.1 validator as well.

Duplicate method/path pairs, equivalent templated paths, duplicate operation IDs,
malformed security requirements and undefined security schemes fail explicitly.
PUT retains its `...Update` ID; PATCH has a separate `...Patch` ID. Multiple Woo
registrations can set `operationIdPrefix` to keep generated client method names unique.
Explicit parameter metadata preserves `style` and `explode`. Query/path/cookie names
remain case-sensitive; header names are merged case-insensitively. Summary,
description and deprecated metadata are emitted as standard operation fields.

`security: []` documents a public operation; omission inherits the document default.
`[{}]` allows an anonymous alternative. These are documentation settings:
`protectedByMiddleware()` still requires authentication and authorization middleware.
The OpenAPI endpoint defaults to `manage_options`; publishing it publicly also
publishes included application metadata.

### Analytics contracts

Analytics endpoints are registered by the application. Attach the report-specific
helper to document its parameters and response schema:

```php
use BetterRoute\Integration\Woo\WooAnalyticsOpenApi;
use BetterRoute\Integration\Woo\WooAnalyticsService;
use BetterRoute\Router\Router;

add_action('rest_api_init', static function (): void {
    $analytics = new WooAnalyticsService();
    $router = Router::make('myapp', 'v1');
    $router->get('/analytics/orders/stats', fn ($request) => $analytics->report('orders/stats', $request))
        ->args(WooAnalyticsOpenApi::args('orders/stats'))
        ->meta(WooAnalyticsOpenApi::meta('orders/stats'))
        ->permission(fn () => current_user_can('view_woocommerce_reports'));
    $router->register();
});
```

Merge `BetterRoute::wooOpenApiComponents()` into export options; it includes all 12
report schemas. Describe the application's real authentication scheme separately.
Responses are `{report, data, meta, comparison?}` without an extra envelope. Money
uses decimal strings, averages can be fractional, empty metric maps serialize as
`{}`, and comparisons do not recursively contain comparisons. Date parameters accept
shop-local datetimes with optional offsets, so their schemas use a pattern rather
than incorrectly requiring RFC3339 offsets.

## WooCommerce HPOS Integration (Optional)

The library can register WooCommerce routes as an optional integration layer.  
It exposes merchant operations under the application's own namespace.

Order line items default to WooCommerce's customer-facing metadata. Each entry
contains the metadata `key`, a display `label` and a sanitized HTML `value`.
WooCommerce formatting filters determine what is visible, including ordinary
plugin fields shown to customers. To hide all item metadata, select `none`.
To keep the 2.1 response shape, configure the service when registering routes:

```php
use BetterRoute\Integration\Woo\WooOrderService;
use BetterRoute\Integration\Woo\WooRouteRegistrar;

add_action('rest_api_init', static function (): void {
    $orders = new WooOrderService(lineItemMeta: 'raw');
    (new WooRouteRegistrar(orderService: $orders))->register('myapp/v1');
});
```

Order lists and totals default to the WooCommerce statuses marked for the admin
All view. Request `status=checkout-draft` to retrieve drafts explicitly. Lists and
ID-based operations exclude refunds, subscriptions and types outside WooCommerce
order views. Reads, updates and deletes return 404 for those IDs.

For shopper-facing product, cart and checkout flows, use WooCommerce's native
`/wc/store/v1` endpoints. The Store API owns its guest cart session, cart
tokens, nonces, CORS headers and checkout lifecycle. Keep cart tokens scoped
to shopper operations. A headless client can read `GET /wc/store/v1/cart` and
send the returned `Cart-Token` on subsequent cart and checkout requests.
WooCommerce 11.3.1 restricts credentialed cross-origin requests to explicitly
allowed origins. See the [Store API guide](https://developer.woocommerce.com/docs/apis/store-api/)
and [cart-token documentation](https://developer.woocommerce.com/docs/apis/store-api/cart-tokens/).

### Extend the native Store API cart

Register a unique extension namespace before the REST endpoints are served. The
example adds a gift option under `extensions.acme-gifts` in the cart response.

```php
use BetterRoute\Integration\Woo\StoreApiCartExtension;

add_action('rest_api_init', static function (): void {
    StoreApiCartExtension::register(
        namespace: 'acme-gifts',
        data: static fn (): array => ['gift' => (bool) WC()->session->get('acme_gift', false)],
        schema: static fn (): array => ['gift' => ['type' => 'boolean', 'readonly' => true]],
        update: static function (array $data): void {
            if (isset($data['gift']) && is_bool($data['gift'])) {
                WC()->session->set('acme_gift', $data['gift']);
            }
        }
    );
}, 5);
```

Send `{"namespace":"acme-gifts","data":{"gift":true}}` to
`POST /wc/store/v1/cart/extensions` with the shopper's Store API nonce or Cart-Token.
Omitting the update callback registers only response data. WooCommerce supplies
the cart session and recalculates totals after an update. The callback receives
an empty array if the request omits `data`. Validate shopper input and expose
only fields that belong in the shopper's cart response.

Registration returns `true` on success, `false` when the Store API is unavailable,
or a `WP_Error` if the namespace is invalid or WooCommerce rejects registration. Use a distinct namespace
per extension because WooCommerce keys callbacks by namespace.

### Register merchant endpoints

```php
use BetterRoute\BetterRoute;

add_action('rest_api_init', function () {
    $woo = BetterRoute::wooRouteRegistrar()->register('better-route/v1', [
        'requireHpos' => true, // Default. Set false to also serve orders with legacy storage.
        'basePath' => 'woo',
        'deleteMode' => 'trash', // force|trash for orders/products/coupons
        'idempotency' => [
            'enabled' => true,
            'requireKey' => true,
            'ttlSeconds' => 600,
            // optional:
            // 'resources' => ['products' => false], // Omitted resource flags default to true.
            // 'store' => new CustomIdempotencyStore(),
        ],
        'permissions' => [
            // defaults are manage_woocommerce for all actions
            'orders.list' => 'manage_woocommerce',
            'orders.get' => 'manage_woocommerce',
            'orders.create' => 'manage_woocommerce',
            'orders.update' => 'manage_woocommerce',
            'orders.delete' => 'manage_woocommerce',
            'products.list' => 'manage_woocommerce',
            'products.get' => 'manage_woocommerce',
            'products.create' => 'manage_woocommerce',
            'products.update' => 'manage_woocommerce',
            'products.delete' => 'manage_woocommerce',
            'customers.list' => 'manage_woocommerce',
            'customers.get' => 'manage_woocommerce',
            'customers.create' => 'manage_woocommerce',
            'customers.update' => 'manage_woocommerce',
            'customers.delete' => 'manage_woocommerce',
            'coupons.list' => 'manage_woocommerce',
            'coupons.get' => 'manage_woocommerce',
            'coupons.create' => 'manage_woocommerce',
            'coupons.update' => 'manage_woocommerce',
            'coupons.delete' => 'manage_woocommerce',
        ],
        // Optional — restrict which CRUD actions each resource exposes.
        // Omit a key to get the full `['list', 'get', 'create', 'update', 'delete']` set.
        'actions' => [
            'customers' => ['list', 'get'], // read-only customers, full CRUD elsewhere
            'coupons' => [], // explicitly expose no coupon routes
        ],
    ]);

    // Optional OpenAPI export from registered Woo routes:
    // $contracts = $woo->contracts(true);
    // $components = BetterRoute::wooOpenApiComponents();
});
```

Under `/wp-json/better-route/v1/woo`, this configuration exposes full CRUD for
orders and products, list/get for customers, and no coupon routes. Omitting
`actions` enables all five actions for each resource. Updates accept PUT and PATCH.

With idempotency enabled for a resource, create (POST) and update (PUT/PATCH)
accept `Idempotency-Key`. A completed identical request replays its saved response.
A missing required key or an invalid key returns 400 (`idempotency_key_required`
or `idempotency_key_invalid`). A different payload under the same key, or a request
still in progress, returns 409 (`idempotency_conflict` or `idempotency_in_progress`).
DELETE is outside this middleware.

In WordPress, without an explicit store the Woo registrar installs and uses the lease-aware wpdb
atomic store. A schema/install failure is reported instead of degrading to a
request-local store. A versioned WordPress option prevents repeated DDL/schema
checks after a successful install or migration. Product `price` is read-only;
customer email and coupon code are required on create; nested order/customer
fields reject unknown keys.

### Configurable customer visibility (1.1.2, #23)

The default remains `customer` accounts. Configure one immutable policy per service
or route registration when other roles are customer-like in your application:

```php
use BetterRoute\Integration\Woo\CustomerRolePolicy;
use BetterRoute\Integration\Woo\WooCustomerService;

$policy = new CustomerRolePolicy(['customer', 'subscriber', 'wholesale_customer']);
$service = new WooCustomerService($policy);
// Or pass 'customerRoles' => $policy to wooRouteRegistrar()->register(...).
```

`role=subscriber`, comma-separated slugs and role arrays only narrow that policy.
Omitting the filter selects all configured roles. List, get, update and delete use
the same visibility rule; constructing a query DTO directly cannot widen it.
Accounts with administrative roles/capabilities, including multi-role accounts and
multisite super administrators, are excluded unless the server explicitly sets
`allowPrivilegedRoles: true`. Explicit capability denials are conservatively excluded
too, matching WordPress user-query semantics. `excludedRoles` adds explicit exclusions.
Configuration never changes user roles. Creation still creates a customer and is
denied if the policy excludes `customer`; native create/edit/delete user checks remain.
Explicitly requested `orders_count` and `total_spent` work for other allowed roles.

Role and stored capability exclusions run before counting/pagination. Arbitrary
dynamic `user_has_cap` filters also run in the object guard; they can remove rows
after the SQL count, so such integrations must account for shorter pages/totals.
Customer metadata rejects known WordPress authorization/session keys on writes and
omits them on reads. Use an application metadata allowlist for third-party secrets.

### Coupon management views (1.1.2, #25)

Coupon lists support `sort=usage_count`, `sort=-usage_count`, `sort=date_expires`
and their descending variants, with a deterministic ID tie-break. Non-expiring
coupons sort last in either direction. Filters execute before counting/pagination:

| Parameter | Values / behavior |
| --- | --- |
| `state` | `active`, `expiring`, `expired`, `exhausted`, `draft`, `scheduled` |
| `status` | Native post status `publish` (default), `draft`, `future` |
| `expiring_days` | 1..3650, default 30; next N times 24 hours |

Draft/scheduled states select their corresponding post status. Conflicting state
and status filters fail validation. Published state precedence is expired, then
exhausted, then active. Expiring is the active subset with a nonzero expiry inside
the window. Expiry equality remains active, matching WooCommerce; usage limit 0
means unlimited. The derived read-only `state` is included in default DTOs. This is
an administrative summary; shopper limits, reserved uses and cart rules still apply
at checkout. Non-published, non-future detail objects are classified as draft.

`meta_data` is absent from all default field sets, including a directly constructed
parser. Request `fields=id,meta_data` explicitly only for trusted clients. Underscore
keys remain hidden; other plugin metadata may still contain sensitive information.
Legacy `expiry_date` values use native Woo date parsing in the shop timezone;
modern empty `date_expires` overrides legacy data. State/expiry SQL normalizes at
most 1000 distinct legacy values per query and reports
`coupon_expiry_migration_required` (503) above that bound, without modifying data.

### WooCommerce Analytics (1.1.2, #24)

`BetterRoute::wooAnalyticsService()->report($report, $request)` is a read-only wrapper
over fixed native `wc-analytics` reports. Register only the reports your application
needs. This example uses the current WordPress user's report capability, including
when the client authenticates with an Application Password.

```php
use BetterRoute\BetterRoute;
use BetterRoute\Http\Response;

add_action('rest_api_init', static function (): void {
    $analytics = BetterRoute::wooAnalyticsService();
    $router = BetterRoute::router('myapp', 'v1');
    $router->get('/analytics/revenue', static function ($request) use ($analytics) {
        return new Response(
            $analytics->report('revenue/stats', $request),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    })->permission(static fn (): bool => current_user_can('view_woocommerce_reports'));
    $router->register();
});
```

Reports: `revenue/stats`, `orders/stats`, `products`, `products/stats`, `categories`,
`customers`, `customers/stats`, `coupons`, `coupons/stats`, `taxes`, `stock`, `variations`.
The service always requires native `view_woocommerce_reports`, preserves the current
user and runs the upstream REST permission checks. Stock retains its extra native
product permissions. It performs no HTTP loopback, user elevation, imports or wrapper
caching. Authentication must establish the native WP user; route intent alone does
not authenticate anyone. Add application rate limits for staff reporting workloads.

For reports with a date window, `after` and `before` accept `YYYY-MM-DDTHH:MM:SS`
with an optional `Z` or `±HH:MM` offset and no fractional seconds. The default
window is the last seven days in the shop timezone. Offsets are converted to that timezone. Windows are
ordered and at most 366 days, or 31 days for hourly intervals. `page` is 1..10000 and
`per_page` is 1..100. `interval` is hour/day/week/month/quarter/year only where the
native report supports it. `orderby`/`order` and `segmentby` use fixed report-specific
allowlists; unsupported parameters (including `_fields`, `context` and cache-refresh
bypasses) fail validation. Customers stats maps the date window to registration
dates and has no pagination/interval parameters. Stock has no date window.
`compare_after` and `compare_before` add one independently validated comparison window.

Responses contain `report`, allowlisted `data` and pagination `meta`; stats return
`totals`/`intervals`, customer stats totals only, and collections return `items`.
Currency values, including monetary averages, are decimal strings; non-monetary
fractional averages remain numeric. Native
links, raw customer contact fields and arbitrary extension properties are omitted.
`meta.totalUnit` distinguishes intervals from collection items. Response collections
and each segment list are limited to 100 entries; this bounds output, not upstream
grouping cost. Comparisons return a second result in `comparison`.

Analytics must be enabled and its native import status available. Unknown, running,
incomplete or insufficient historical coverage returns `analytics_data_not_ready`
(503), for both windows. Initialize/import Analytics through WooCommerce before use.
`meta.readiness=idle` describes the native import state, not a guarantee of realtime
synchronization. Stock does not depend on import readiness. Disabled analytics and
unavailable native reports produce sanitized 503 errors; permissions produce 403.

## Error Contract

Better Route handler errors use the envelope below. WordPress may reject authentication,
permissions or native argument validation before the handler runs; these responses
retain its `{code, message, data}` shape. The OpenAPI `ErrorResponse` accepts both.
HTTP HEAD and inline 204/304 responses have no documented response body.

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Invalid request.",
    "requestId": "req_...",
    "details": {
      "fieldErrors": {
        "title": ["required"]
      }
    }
  }
}
```

## Local Quality Commands

GitHub CI runs for pull requests to `main` and again after a push to `main`.
The quality matrix covers PHP 8.3, 8.4 and 8.5; the native WP/Woo jobs cover PHP
8.3 and 8.5 with HPOS and CPT.
Jobs use Ubuntu 24.04, bounded timeouts, a read-only repository token and
Node.js 24 Actions pinned to full commit SHAs. Dependabot proposes weekly Action
updates. Develop through short-lived PR branches; merged branches are deleted.

```bash
composer test
composer analyse
composer cs-check
php tests/openapi/export.php /tmp/better-route-openapi.json
python -m pip install -r tests/openapi/requirements.txt
python tests/openapi/validate.py /tmp/better-route-openapi.json
```

The CI workflow installs disposable WordPress 6.9.4 / WooCommerce 10.9.4 and
WordPress 7.2 / WooCommerce 11.3.1 sites. Each runs the service and Analytics
suites and validates synthetic native responses against the exported schemas.
HTTP tests cover REST response processing, CORS, Store API shopping carts,
guest checkout with a free virtual product and guest order retrieval.
`BR_OPENAPI_SAMPLE_DIR` optionally captures smoke-only samples outside the webroot;
use it exclusively with disposable synthetic data. A separate OpenAPI job validates
empty exports, CPT/table CRUD, authentication contracts and positive/negative inputs.
To reproduce on a **disposable database only**, install/activate WooCommerce, set
the desired storage option, run `WC_Install::create_tables()`, then execute:

```bash
wp eval "require '/absolute/path/better-route/tests/smoke/woo-services-smoke.php';"
wp eval "require '/absolute/path/better-route/tests/smoke/woo-analytics-smoke.php';"
```

These fixtures create/delete synthetic users, roles, coupons, products and orders.
Mail/HTTP are blocked during execution. Analytics lookup rows are populated with
native Woo import methods; import-readiness states use request-local controlled
providers. The suites do not validate a complete background import or external
identity provider. HTTP authentication was separately checked on local loopback
using native WordPress Application Passwords.

## Current Status

Version 2.2.0, PHP 8.3+. See [migration guidance](MIGRATING.md) before updating an existing deployment, especially one using ownership policies, idempotency, custom customer roles or middleware-authenticated WordPress users.

### PHP 8.3 hardening

- `#[SensitiveParameter]` redacts annotated Better Route argument frames for secrets,
  credentials, JWT claims and single-use token context, including nested helpers and
  the library's default authentication closures. Interfaces and implementations are
  annotated separately because parameter attributes do not propagate.
- This is argument redaction, not a general log scrubber. Exception messages, stored
  object properties, request/context objects, globals and arguments passed onward to
  PHP builtins, WordPress or external callbacks can still contain sensitive data.
  Do not expose detailed exceptions publicly or log raw requests/tokens.
- `#[Override]` makes PHP check interface implementation methods at class load time.
  Typed constants retain their existing names and values.
- Existing immutable request/response, route and Woo query/policy objects are now
  readonly classes. Undeclared dynamic properties fail; contained objects remain
  mutable. Use `RequestContext::withAttribute()` for per-request extension data.

These changes strengthen error handling and enforce existing contracts. No measured
performance improvement is claimed. JSON decoding remains a single parse rather
than adding a redundant `json_validate()` call before `json_decode()`.

## Changelog

### 2.2.0 — 2026-12-09

- Default to WooCommerce display metadata for order line items. The service also supports legacy raw entries and hiding item metadata entirely.
- Restrict merchant order reads and writes to viewable order types, excluding refunds and subscriptions.
- Use admin-visible order statuses for the default list. Checkout drafts remain available through an explicit status filter.

### 2.1.0 — 2026-12-09

- Register native Store API cart extension data and an optional update callback with `StoreApiCartExtension::register()`.
- Configure WordPress 7.2 REST response processing per endpoint with `dataProcessing()`.
- Respect WordPress 7.2 CORS method filters and bind policies to the selected handler, including overlapping routes and preflight requests.
- Validate configured CORS origins consistently, including wildcard origins used with credentials.
- Surface a WooCommerce payment-completion failure to callers of `set_paid`. Check the order and payment provider before retrying.
- Cover native WooCommerce Store API carts and checkout alongside the existing merchant CRUD and analytics checks.

### 2.0.0 — 2026-10-20

- Require PHP 8.3 and test PHP 8.3–8.5; keep the published 1.1.2 release on PHP 8.1.
- Redact sensitive library argument frames, including nested JWT/claims helpers.
- Enforce interface overrides, readonly DTO classes and typed constant contracts.
- Add regressions with exception argument collection enabled and class-loading checks.
- Bind Resource ownership authorization to the same URL ID as the handler. Query/body
  IDs cannot select a different authorization object. Add isolated regression tests
  and native WordPress REST denial/no-side-effect checks for GET/PUT/PATCH/DELETE.
- Pin Node 24 Actions to verified commits, require all six quality/runtime/schema
  jobs before merge and run the same checks again on main. Propose Action updates
  through Dependabot; delete merged branches automatically.

### 1.1.2 — 2026-10-20

- Add configurable customer visibility shared across list/detail/mutations, with privileged-user exclusion and protected authorization/session metadata.
- Add coupon state/status filters, numeric usage/expiry sorting and opt-in metadata. Block internal coupon metadata from invoking native setters; usage counts stay read-only.
- Add twelve opt-in native Analytics reports with current-user permissions, bounded queries, comparison windows, historical import readiness and allowlisted decimal-money DTOs.
- Harden OpenAPI 3.1 export: unique operation IDs (PATCH uses `...Patch`), nested local references, explicit security validation, correct empty maps, WP exclusive bounds, native error shapes and Analytics helper contracts.
- Validate serialized documents and native wire responses in CI. Quality checks cover PHP 8.1–8.4; WP/Woo runtime checks cover PHP 8.1/8.3 and HPOS/CPT. Keep the PHP minimum at 8.1; no new database migration.

### 1.1.1 — 2026-09-21

Bug fixes for existing APIs; no new Store API endpoints:

- Separate cache and idempotency records by namespace, concrete route and URL captures, including requests whose merged query/body params mask a path ID. Identical retries still replay; changed payloads conflict.
- Scope JWT/Bearer/Application Password native WP identity to the downstream pipeline and restore it on success or failure. Unmapped tokens cannot inherit an ambient user; replacing an identity clears stale derived context attributes.
- Calculate Woo order items/taxes before staging status transitions, recalculate address-only updates, initialize gateway hooks and save before payment completion. Repeated `set_paid` updates do not repeat paid events.
- Preserve fractional order quantities and inventory; reject writes that Woo's stock configuration would silently truncate. Align OpenAPI numeric quantity schemas.
- Add regression tests and disposable CLI/HTTP smoke plugins. Document idempotency rollout/rollback coordination, authentication scope and earlier 1.1 security migration requirements in [MIGRATING.md](MIGRATING.md).

### 1.1.0 — 2026-07-13

Security, atomicity, REST compatibility, and deterministic behavior:

- Raw Router routes now deny by default for every HTTP method; public and middleware-protected intent is explicit. Route groups unwind safely after exceptions, handler resolution supports static/union-typed callables, and WordPress registration fails clearly outside `rest_api_init` or when core rejects a route.
- CPT reads fail closed on missing/private/password-protected visibility data. Custom visibility callbacks now produce correct visible totals/pages, while invariant WP query arguments cannot be overridden through filters.
- Native WordPress user identity now scopes cache, idempotency, and rate-limit keys even without an auth middleware attribute. HMAC identities populate the shared auth context.
- CORS is authoritative over WordPress core headers for matched routes, validates all configured header tokens/origins, and handles allowed/denied preflight before dispatch.
- ETags preserve WordPress REST status/data/headers, support weak/list matching, and produce correct `304` responses. WordPress errors and non-2xx responses are never cached.
- Rate limiting now requires atomic persistent-cache increments or uses a MySQL-locked transient update; `429` errors include `Retry-After` and rate-limit headers.
- Atomic idempotency uses unforgeable reservation leases, bounded keys, deep canonical fingerprints, and data-only response serialization. Failed requests remain reserved by default. Woo write routes use the atomic store across orders, products, customers, and coupons.
- Optimistic locking encloses version resolution and the write in a per-resource MySQL critical section for cooperating Better Route writers.
- Woo order payloads are fully validated before persistence and order writes run in a Woo transaction. Product/customer/coupon validation is strict, coupon-code updates are uniqueness-locked, OpenAPI inputs match runtime behavior, empty action lists disable a resource, and list ordering has an ID tie-breaker.
- OpenAPI derives path/query parameters from route args, permits explicit overrides, documents `OPTIONS` as `204`, and lets custom responses replace defaults.
- JWT max-lifetime enforcement requires both `iat` and `exp`; unknown-key JWKS refreshes are throttled and preserve last-known-good keys on fetch failure.
- SQL `NULL` writes are real SQL nulls, custom-table default ordering uses the primary key, response/error headers are validated, WP error details are allowlisted, and telemetry failures cannot mask application results.
- Verified locally against PHP 8.3, WordPress 7.0.1, WooCommerce 10.9.4 with HPOS, PHPUnit, PHPStan, coding standards, and live REST/Woo smoke tests.

### 1.0.0 — 2026-07-12

First stable release. Consolidates the 0.3–0.6 development line and adds a full pre-1.0 hardening pass across security, correctness, and the WooCommerce integration layer. All items below are verified by the test suite (135 tests), PHPStan, and a live WordPress 7.0 / WooCommerce 10.9 HPOS install.

Hardening pass (security, correctness, WooCommerce).

Security:
- `TrustedProxyClientIpResolver` now resolves the client IP by walking `X-Forwarded-For` right-to-left and skipping trusted-proxy hops, instead of trusting the (spoofable) leftmost entry. Prevents client-IP spoofing that could bypass `IpAllowlistMiddleware`, forge rate-limit buckets, and falsify audit IPs.
- `WpClaimsUserMapper` no longer maps `email`/`login` claims to WordPress users by default (email/login claim lists are now empty). When enabled, email mapping requires a truthy `email_verified` claim (`$requireEmailVerified`, default true). Prevents account takeover from unverified third-party-issuer email claims. Prefer a `user_id` claim or an issuer-scoped custom resolver.
- `CorsPolicy` now throws if constructed with a wildcard origin (`*`) together with `allowCredentials: true`.
- `HmacSignatureMiddleware` can optionally sign the canonicalized query string (`$signQueryString`); query params remain unauthenticated by default (documented on the constructor).
- `WpCacheSingleUseTokenStore` now requires a persistent object cache (throws otherwise) so single-use consumption is actually atomic; use `WpdbSingleUseTokenStore` on installs without one.
- `WpdbIdempotencyStore` / `WpdbAtomicIdempotencyStore` restrict `unserialize()` to the library's own `Response` class (no arbitrary object injection).
- `JwtAuthMiddleware` / `BearerTokenAuthMiddleware` treat token-supplied (granted) scopes as literals; a trailing-`*` wildcard on a granted scope is honored only via the new `allowGrantedScopeWildcards` opt-in. Server-defined required-scope wildcards are unchanged.
- `HttpJwksProvider` uses `wp_safe_remote_get()` with bounded redirects and response size.
- The error envelope no longer leaks internal exception class names or raw messages for uncaught throwables (400/500 are generic; intentional `ApiException` detail is preserved).

Correctness:
- `WpdbAdapter` list no longer calls `$wpdb->prepare()` on the binding-less COUNT query (avoided a `_doing_it_wrong` notice on every unfiltered list).
- Optimistic-lock "precondition required" now returns `428` via `PreconditionRequiredException` (was `412`).
- `CachingMiddleware` no longer caches non-2xx responses; documented the auth-before-cache ordering requirement.
- CPT delete treats a `null` return from `wp_delete_post()`/`wp_trash_post()` as failure.
- Single-use token salt derives from the documented `wp_salt('auth')` scheme.

WooCommerce:
- Variation line items are now priced from the actual variation product, not the parent.
- Order and product `search` use the supported `s` query var (previously a silently-ignored `search` var).
- Customer delete loads `wp-admin/includes/user.php` so `wp_delete_user()` works in REST context.
- Order line-item replacement is rejected on stock-reduced orders (prevents silent stock corruption).
- Monetary fields (order/line-item/coupon/customer) are serialized as decimal strings; OpenAPI money types aligned to `string`.
- HPOS-unavailable now returns `503` (was `409`); product routes no longer require HPOS.
- Product `price` is read-only (derived field); set `regular_price`/`sale_price`.
- WooCommerce `WC_Data_Exception` from CRUD setters maps to `400` instead of `500`.
- Product `price` sort removed (unsupported/unsorted in WC); order `total` sort retained (verified on HPOS).
- Coupon code filter/create resolve through `wc_get_coupon_id_by_code()` with a duplicate-code `409` guard.
- Customer list no longer computes `orders_count`/`total_spent` by default (avoids an N+1; request them explicitly).
- Added `HposGuard::declareCompatibility(__FILE__)` helper for host plugins to declare HPOS compatibility.

### 0.6.0

Security and auth primitives for integration-heavy REST APIs. Full details and usage examples live in the docs: [Release notes — v0.6.0](https://lonsdale201.github.io/better-docs/docs/better-route/release-notes/v0.6.0/).

- Added `Rs256JwksJwtVerifier` for `RS256` and `ES256` JWTs backed by JWKS, with strict JOSE `kid` matching, explicit algorithm allowlisting, issuer/audience/time claim validation, and rejection of `none`/`HS*` algorithms.
- Added `JwksProviderInterface`, `HttpJwksProvider`, and `StaticJwksProvider`. HTTP fetches require `https`, use `sslverify => true`, cache through transients, strip private JWK fields defensively, and support `better_route/jwks_refresh` cache invalidation.
- Added `BetterRoute\Support\Crypto` and `CryptoEncoding` for CSPRNG token generation, hex/base64/base64url encoding, strict base64url decoding, and constant-time string comparison.
- Added `TrustedProxyClientIpResolver`, `ClientIpResolverInterface`, `CidrMatcher`, and `IpAllowlistMiddleware` for IPv4/IPv6 CIDR matching and trusted-proxy aware client IP resolution.
- Added `HmacSignatureMiddleware`, `HmacSecretProviderInterface`, and `ArrayHmacSecretProvider` for multi-key request signature verification with timestamp replay-window enforcement.
- Added `SingleUseTokenMiddleware`, `SingleUseTokenStoreInterface`, `ArraySingleUseTokenStore`, `WpdbSingleUseTokenStore`, and `WpCacheSingleUseTokenStore` for atomic one-time token consumption. Token values are hashed before storage helpers are used.
- Added `OAuthErrorNormalizer` and route-level `->meta(['error_format' => 'oauth_rfc6749'])` support for OAuth-style error responses.
- `Hs256JwtVerifier` now uses the shared `Crypto` helper for constant-time signature comparison and base64url decoding.
- `Http\ClientIpResolver` delegates internally to the hardened trusted-proxy resolver while preserving its existing constructor and `resolve(?array $server = null)` API.
- `RateLimitMiddleware` accepts either the legacy `Http\ClientIpResolver` or the new `Middleware\Network\ClientIpResolverInterface`.
- `Router` now passes normalized route metadata into `RequestContext` attributes as `routeMeta`, enabling route-scoped normalizers without changing handler signatures.
- Updated `Support\Version::VERSION` to `0.6.0-dev`.

### 0.5.0

Public-client and account API hardening. Full details and usage examples live in the docs: [Release notes — v0.5.0](https://lonsdale201.github.io/better-docs/docs/better-route/release-notes/v0.5.0).

- Added `AtomicIdempotencyMiddleware` and atomic idempotency store contracts for side-effectful write routes.
- Added `WpdbAtomicIdempotencyStore` with `INSERT IGNORE` reservation semantics and a dedicated installable table schema.
- Added `ArrayAtomicIdempotencyStore` for tests and non-production local use.
- Added `CorsMiddleware` and `CorsPolicy` for explicit origin allowlists, credential support, exposed headers, and preflight `OPTIONS` responses.
- Added `Router::options()` and public-by-default `OPTIONS` route permissions for explicit preflight endpoints.
- Added `OwnershipGuardMiddleware` for route-level owner checks based on the authenticated `auth` context or current WP user.
- Added `OwnedResourcePolicy::currentUserOwns()` for Resource DSL ownership policies.
- Added `AuditEnricherMiddleware` and taught `AuditMiddleware` to merge safe `audit` context attributes into emitted events.
- Updated `RateLimitMiddleware` so array handler responses are wrapped into `Response` and still receive rate-limit headers.
- Updated `Support\Version::VERSION` to `0.5.0-dev`.

### 0.4.0

Security and route intent:

- Made raw Router write routes deny-by-default unless `permission()`, `protectedByMiddleware()`, or `publicRoute()` is explicit.
- Added explicit route intent helpers: `protectedByMiddleware()` for middleware-authenticated routes and `publicRoute()` for intentionally public routes.

### 0.3.0

Security and hardening:

- Fixed route `id` handling so resource and Woo endpoints prefer URL route parameters over merged request parameters.
- Hardened error responses so unexpected server errors no longer expose internal exception messages or classes.
- Hardened JWT handling with required `exp` by default, optional issuer/audience checks, max lifetime, and max token size.
- Removed default numeric `sub` to WP user ID mapping from `WpClaimsUserMapper`.
- Made custom table resource reads deny-by-default unless an explicit policy is configured.
- Made cache, idempotency, and rate-limit default keys identity-aware.
- Restricted Woo customer endpoints to customer users and added user capability checks for create/update/delete operations.
- Protected Woo meta keys (`_...`) are no longer writable or returned by default.
- Hardened CPT writes with WordPress capability checks around publish/status/author/delete operations.
- Hardened `WpdbAdapter` by rejecting cross-database table names and structured write payloads.
- OpenAPI document route now defaults to `manage_options` instead of public access.
- Sanitized accepted `X-Request-ID` values.

New features:

- Added Resource `writeSchema()` / `payloadSchema()` for write validation, coercion, sanitization, required fields, ranges, lengths, regex, enum, email, and URL checks.
- Added Resource `fieldPolicy()` for field-level write authorization.
- Added `ResourcePolicy` presets: `adminOnly()`, `publicReadPrivateWrite()`, `capabilities()`, and `callbacks()`.
- Added `deleteMode('trash'|'force')` for CPT resources.
- Added Woo `deleteMode` option for orders, products, and coupons.
- Added strict OpenAPI schema mode via `strictSchemas => true`.
- Added `ETagMiddleware` with `If-None-Match` / `304 Not Modified` support.
- Added `ClientIpResolver` with trusted proxy support.
- Added `WpObjectCacheRateLimiter`.
- Added `WpdbIdempotencyStore`.

Developer experience:

- Composer scripts now run tools through `php vendor/bin/...`, avoiding executable-bit issues on some deployments.
- Expanded regression coverage for security defaults, resource validation, OpenAPI strict mode, ETag handling, and WP-backed stores.
