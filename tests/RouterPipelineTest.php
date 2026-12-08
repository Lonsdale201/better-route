<?php

declare(strict_types=1);

namespace BetterRoute\Tests;

use BetterRoute\Http\RequestContext;
use BetterRoute\Http\Response;
use BetterRoute\Middleware\MiddlewareInterface;
use BetterRoute\Middleware\WordPressRouteMiddlewareInterface;
use BetterRoute\Router\DispatcherInterface;
use BetterRoute\Router\RouteDefinition;
use BetterRoute\Router\Router;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RouterPipelineTest extends TestCase
{
    public function testCachedRouteFromVersionTwoRetainsCoreProcessingDefaults(): void
    {
        // Serialized by 2.0.0 with a named handler, as in a persistent route cache.
        $cached = 'O:34:"BetterRoute\Router\RouteDefinition":7:{s:6:"method";s:3:"GET";'
            . 's:3:"uri";s:7:"/status";s:7:"handler";s:10:"get_status";s:11:"middlewares";a:0:{}'
            . 's:4:"args";a:0:{}s:18:"permissionCallback";N;s:4:"meta";a:0:{}}';
        $route = unserialize($cached, ['allowed_classes' => [RouteDefinition::class]]);
        self::assertInstanceOf(RouteDefinition::class, $route);
        self::assertNull($route->dataProcessing);
        self::assertNull($route->withArgs([])->dataProcessing);
        foreach ([$route, $route->withDataProcessing(false)] as $current) {
            $restored = unserialize(serialize($current), ['allowed_classes' => [RouteDefinition::class]]);
            self::assertSame($current->dataProcessing, $restored->dataProcessing);
        }
    }

    public function testDataProcessingSurvivesRouteBuilderUpdates(): void
    {
        $router = Router::make('better-route', 'v1');
        $router->get('/ping', static fn (): array => [])->dataProcessing(false)
            ->args([])->middleware([])->publicRoute()->meta(['tags' => ['status']]);
        $router->post('/ping', static fn (): array => [])->dataProcessing(false)
            ->dataProcessing(['embed' => false])->publicRoute();
        $router->get('/plain', static fn (): array => [])->publicRoute();
        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);

        self::assertFalse($dispatcher->registrations[0]['route']->dataProcessing);
        self::assertSame(['embed' => false], $dispatcher->registrations[1]['route']->dataProcessing);
        self::assertNull($dispatcher->registrations[2]['route']->dataProcessing);
    }

    public function testCustomDispatcherPreservesTwoArgumentMiddlewareRegistration(): void
    {
        $middleware = new class () implements WordPressRouteMiddlewareInterface {
            /** @var list<string> */
            public array $registered = [];

            public function registerWordPressRoute(string $namespace, string $route): void
            {
                $this->registered = [$namespace, $route];
            }
        };
        $router = Router::make('better-route', 'v1');
        $router->get('/ping', static fn (): array => [])->publicRoute()->middleware([$middleware]);
        $router->register(new InMemoryDispatcher());

        self::assertSame(['better-route/v1', '/ping'], $middleware->registered);
    }

    public function testMiddlewareOrderIsGlobalGroupRoute(): void
    {
        $trace = [];
        $router = Router::make('better-route', 'v1')
            ->middleware([
                static function (RequestContext $context, callable $next) use (&$trace): mixed {
                    $trace[] = 'global';
                    return $next($context);
                },
            ]);

        $router->group('/admin', function (Router $r) use (&$trace): void {
            $r->middleware([
                static function (RequestContext $context, callable $next) use (&$trace): mixed {
                    $trace[] = 'group';
                    return $next($context);
                },
            ]);

            $r->get('/ping', static function () use (&$trace): array {
                $trace[] = 'handler';
                return ['pong' => true];
            })->middleware([
                static function (RequestContext $context, callable $next) use (&$trace): mixed {
                    $trace[] = 'route';
                    return $next($context);
                },
            ])->meta(['operationId' => 'adminPing'])
                ->publicRoute();
        });

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);

        self::assertCount(1, $dispatcher->registrations);
        $registration = $dispatcher->registrations[0];

        self::assertSame('better-route/v1', $registration['namespace']);
        self::assertSame('/admin/ping', $registration['route']->uri);
        self::assertTrue(($registration['permissionCallback'])());

        $response = ($registration['callback'])(new FakeRequest('req_test_1'));

        self::assertSame(['global', 'group', 'route', 'handler'], $trace);
        self::assertSame(200, $response['status']);
        self::assertSame(['pong' => true], $response['body']);
        self::assertSame('adminPing', $registration['route']->meta['operationId']);
    }

    public function testMiddlewareShortCircuitSkipsHandler(): void
    {
        $trace = [];
        $router = Router::make('better-route', 'v1')
            ->middleware([
                static function (RequestContext $context, callable $next): mixed {
                    return $next($context);
                },
            ]);

        $router->get('/blocked', static function () use (&$trace): array {
            $trace[] = 'handler';
            return ['ok' => true];
        })->middleware([
            static function () use (&$trace): Response {
                $trace[] = 'short-circuit';
                return new Response(['blocked' => true], 403);
            },
        ]);

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);
        $registration = $dispatcher->registrations[0];
        $response = ($registration['callback'])(new FakeRequest('req_test_2'));

        self::assertSame(['short-circuit'], $trace);
        self::assertSame(403, $response['status']);
        self::assertSame(['blocked' => true], $response['body']);
    }

    public function testThrowableIsNormalizedWithRequestId(): void
    {
        $router = Router::make('better-route', 'v1');
        $router->get('/boom', static function (): void {
            throw new RuntimeException('Boom');
        });

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);
        $registration = $dispatcher->registrations[0];
        $response = ($registration['callback'])(new FakeRequest('req_test_3'));

        self::assertSame(500, $response['status']);
        self::assertSame('internal_error', $response['body']['error']['code']);
        self::assertSame('Unexpected error.', $response['body']['error']['message']);
        self::assertSame('req_test_3', $response['body']['error']['requestId']);
        self::assertSame([], $response['body']['error']['details']);
    }

    public function testRouteBuilderSetsArgsMetaAndPermission(): void
    {
        $router = Router::make('better-route', 'v1');
        $router->get('/items', static fn (): array => ['ok' => true])
            ->args(['limit' => ['type' => 'integer']])
            ->meta(['operationId' => 'listItems'])
            ->permission(static fn (): bool => false);

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);
        $registration = $dispatcher->registrations[0];

        self::assertSame(['limit' => ['type' => 'integer']], $registration['route']->args);
        self::assertSame('listItems', $registration['route']->meta['operationId']);
        self::assertFalse(($registration['permissionCallback'])());
    }

    public function testAllRoutesDenyByDefault(): void
    {
        $router = Router::make('better-route', 'v1');
        $router->post('/items', static fn (): array => ['ok' => true]);

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);
        $registration = $dispatcher->registrations[0];

        self::assertFalse(($registration['permissionCallback'])());

        $readRouter = Router::make('better-route', 'v1');
        $readRouter->get('/items', static fn (): array => ['ok' => true]);
        $readDispatcher = new InMemoryDispatcher();
        $readRouter->register($readDispatcher);
        self::assertFalse(($readDispatcher->registrations[0]['permissionCallback'])());
    }

    public function testWriteRoutesCanExplicitlyDeferProtectionToMiddleware(): void
    {
        $router = Router::make('better-route', 'v1');
        $router->post('/items', static fn (): array => ['ok' => true])
            ->protectedByMiddleware('bearerAuth');

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);
        $registration = $dispatcher->registrations[0];

        self::assertTrue(($registration['permissionCallback'])());
        self::assertSame('bearerAuth', $registration['route']->meta['security']);
        self::assertTrue($registration['route']->meta['protectedByMiddleware']);
    }

    public function testRoutesCanBeExplicitlyPublic(): void
    {
        $router = Router::make('better-route', 'v1');
        $router->post('/webhook', static fn (): array => ['ok' => true])
            ->publicRoute();

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);
        $registration = $dispatcher->registrations[0];

        self::assertTrue(($registration['permissionCallback'])());
        self::assertSame([], $registration['route']->meta['security']);
    }

    public function testOptionsRoutesMustBeExplicitlyPublic(): void
    {
        $router = Router::make('better-route', 'v1');
        $router->options('/items', static fn (): Response => new Response(null, 204));

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);
        $registration = $dispatcher->registrations[0];

        self::assertSame('OPTIONS', $registration['route']->method);
        self::assertFalse(($registration['permissionCallback'])());
    }

    public function testMiddlewareFactoryResolvesConstructorDependencies(): void
    {
        $trace = [];

        $router = Router::make('better-route', 'v1')
            ->middlewareFactory(static function (string $class): mixed {
                if ($class === PrefixMiddleware::class) {
                    return new PrefixMiddleware('prefixed');
                }

                return null;
            })
            ->middleware([PrefixMiddleware::class]);

        $router->get('/factory', static function (RequestContext $context) use (&$trace): array {
            $trace[] = (string) ($context->attributes['prefix'] ?? '');
            return ['ok' => true];
        });

        $dispatcher = new InMemoryDispatcher();
        $router->register($dispatcher);
        $response = ($dispatcher->registrations[0]['callback'])(new FakeRequest('req_test_4'));

        self::assertSame(200, $response['status']);
        self::assertSame(['prefixed'], $trace);
    }
}

final class InMemoryDispatcher implements DispatcherInterface
{
    /** @var list<array{namespace: string, route: RouteDefinition, callback: callable, permissionCallback: callable}> */
    public array $registrations = [];

    public function register(
        string $namespace,
        RouteDefinition $route,
        callable $callback,
        callable $permissionCallback
    ): void {
        $this->registrations[] = [
            'namespace' => $namespace,
            'route' => $route,
            'callback' => $callback,
            'permissionCallback' => $permissionCallback,
        ];
    }
}

final class FakeRequest
{
    public function __construct(private readonly string $requestId)
    {
    }

    public function get_header(string $name): string
    {
        return strtolower($name) === 'x-request-id' ? $this->requestId : '';
    }
}

final class PrefixMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly string $prefix)
    {
    }

    public function handle(RequestContext $context, callable $next): mixed
    {
        return $next($context->withAttribute('prefix', $this->prefix));
    }
}
