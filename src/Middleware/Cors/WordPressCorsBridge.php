<?php

declare(strict_types=1);

namespace BetterRoute\Middleware\Cors;

final class WordPressCorsBridge
{
    /** @var array<string, ?CorsMiddleware> Route patterns, with a policy for legacy path-wide registrations. */
    private static array $routes = [];
    /** @var \WeakMap<\Closure, CorsMiddleware>|null */
    private static ?\WeakMap $endpoints = null;
    /** @var \WeakMap<object, true>|null */
    private static ?\WeakMap $filteredRequests = null;
    private static bool $installed = false;

    public static function register(string $namespace, string $route, CorsMiddleware $middleware, ?\Closure $callback = null): void
    {
        $pattern = '#^/' . preg_quote(trim($namespace, '/'), '#') . str_replace('#', '\\#', $route) . '$#i';
        if ($callback === null) {
            self::$routes[$pattern] = $middleware;
        } else {
            self::$routes[$pattern] ??= null;
            self::$endpoints ??= new \WeakMap();
            self::$endpoints[$callback] = $middleware;
        }

        if (self::$installed || !function_exists('add_filter')) {
            return;
        }

        add_filter('rest_pre_dispatch', [self::class, 'preDispatch'], 9, 3);
        add_filter('rest_pre_serve_request', [self::class, 'seedCoreMethods'], 9, 4);
        add_filter('rest_allowed_cors_methods', [self::class, 'observeCoreMethods'], PHP_INT_MAX, 2);
        add_filter('rest_pre_serve_request', [self::class, 'serve'], 20, 4);
        self::$installed = true;
    }

    public static function preDispatch(mixed $response, mixed $server, mixed $request): mixed
    {
        // WordPress initializes this filter with `null`, but third-party filters
        // commonly use `false` as the equivalent "not handled" sentinel.
        if ($response !== null && $response !== false) {
            return $response;
        }

        if (!$request instanceof \WP_REST_Request || $request->get_method() !== 'OPTIONS'
            || trim((string) $request->get_header('access-control-request-method')) === '') {
            return $response;
        }

        $middleware = self::middlewareFor($request, $server);
        if ($middleware === null) {
            return $response;
        }

        $headers = $middleware->headersForRequest($request);
        if ($headers === [] && $middleware->rejectsDisallowedOrigins()) {
            return self::wpResponse([
                'error' => [
                    'code' => 'cors_origin_denied',
                    'message' => 'Origin is not allowed.',
                    'details' => [],
                ],
            ], 403, []);
        }

        return self::wpResponse(null, 204, $headers);
    }

    /** Core 7.2 seeds its filter from the response, which may have lost its headers during enveloping. */
    public static function seedCoreMethods(mixed $served, mixed $result, mixed $request, mixed $server): mixed
    {
        if ($result instanceof \WP_HTTP_Response
            && !array_key_exists('access-control-allow-methods', array_change_key_case($result->get_headers()))) {
            $headers = self::middlewareFor($request, $server, $result)?->headersForRequest($request) ?? [];
            if (isset($headers['Access-Control-Allow-Methods'])) {
                $result->header('Access-Control-Allow-Methods', $headers['Access-Control-Allow-Methods']);
            }
        }

        return $served;
    }

    /** WordPress 7.2+ invokes this while serving CORS. Core still validates and sends the final list. */
    public static function observeCoreMethods(mixed $methods, mixed $request = null): mixed
    {
        if (is_object($request)) {
            self::$filteredRequests ??= new \WeakMap();
            self::$filteredRequests[$request] = true;
        }

        return $methods;
    }

    public static function serve(mixed $served, mixed $result, mixed $request, mixed $server): mixed
    {
        $middleware = self::middlewareFor($request, $server, $result);
        if ($middleware === null || headers_sent()) {
            return $served;
        }

        $headers = $middleware->headersForRequest($request);
        if (isset(self::$filteredRequests[$request]) && isset($headers['Access-Control-Allow-Methods'])) {
            // Read the wire result after core and other filters. Absence is an intentional empty list.
            $coreMethods = self::headerTokens('Access-Control-Allow-Methods');
            $localMethods = array_map(trim(...), explode(',', $headers['Access-Control-Allow-Methods']));
            $methods = array_intersect($localMethods, $coreMethods);
            if ($methods === []) {
                unset($headers['Access-Control-Allow-Methods']);
            } else {
                $headers['Access-Control-Allow-Methods'] = implode(', ', $methods);
            }
        }

        $headers['Vary'] = method_exists($request, 'get_method') && $request->get_method() === 'OPTIONS'
            ? 'Origin, Access-Control-Request-Method' : 'Origin';
        self::replaceCorsHeaders($headers);

        return $served;
    }

    private static function middlewareFor(mixed $request, mixed $server, mixed $result = null): ?CorsMiddleware
    {
        if (!$request instanceof \WP_REST_Request || !$server instanceof \WP_REST_Server) {
            return null;
        }
        // Normal dispatch records the actual callback, even when two route patterns overlap.
        if ($result instanceof \WP_REST_Response) {
            $matched = $result->get_matched_handler()['callback'] ?? null;
            if ($matched instanceof \Closure && isset(self::$endpoints[$matched])) {
                return self::$endpoints[$matched];
            }
        }

        $path = $request->get_route();
        $bindings = array_filter(self::$routes, static fn (string $regex): bool => preg_match($regex, $path) === 1, ARRAY_FILTER_USE_KEY);
        if ($bindings === []) {
            return null;
        }
        $legacy = null;
        foreach ($bindings as $policy) {
            $legacy = $policy ?? $legacy;
        }
        $method = $request->get_method();
        if ($method === 'OPTIONS') {
            $requested = trim((string) $request->get_header('access-control-request-method'));
            $method = $requested === '' ? 'OPTIONS' : strtoupper($requested);
        }

        // Preflight precedes route matching. Follow core namespace, route and handler order.
        $groups = [];
        foreach ($server->get_namespaces() as $namespace) {
            if (str_starts_with(trim($path, '/') . '/', $namespace)) {
                $groups[] = $server->get_routes($namespace);
            }
        }
        $routes = $groups === [] ? $server->get_routes() : array_merge(...$groups);
        $fallback = null;
        foreach ($routes as $route => $handlers) {
            if (preg_match('@^' . $route . '$@i', $path) !== 1) {
                continue;
            }
            $selected = null;
            $options = null;
            foreach ($handlers as $handler) {
                $methods = $handler['methods'];
                $checked = $method === 'HEAD' && empty($methods['HEAD']) ? 'GET' : $method;
                if ($selected === null && !empty($methods[$checked])) {
                    $selected = $handler;
                }
                if ($options === null && !empty($methods['OPTIONS'])) {
                    $options = $handler;
                }
            }
            $optionsPolicy = self::endpointPolicy($options['callback'] ?? null);
            if ($selected !== null) {
                return self::endpointPolicy($selected['callback']) ?? $optionsPolicy ?? $legacy;
            }
            $fallback ??= $options;
        }

        return self::endpointPolicy($fallback['callback'] ?? null) ?? $legacy;
    }

    private static function endpointPolicy(mixed $callback): ?CorsMiddleware
    {
        return $callback instanceof \Closure ? (self::$endpoints[$callback] ?? null) : null;
    }

    /**
     * @param array<string, string> $headers
     */
    private static function replaceCorsHeaders(array $headers): void
    {
        $corsHeaders = [
            'Access-Control-Allow-Origin',
            'Access-Control-Allow-Methods',
            'Access-Control-Allow-Headers',
            'Access-Control-Allow-Credentials',
            'Access-Control-Expose-Headers',
            'Access-Control-Max-Age',
        ];
        foreach ($corsHeaders as $name) {
            header_remove($name);
        }

        $vary = self::headerTokens('Vary');
        header_remove('Vary');

        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'vary') {
                foreach (explode(',', $value) as $token) {
                    $token = trim($token);
                    if ($token !== '') {
                        $vary[] = $token;
                    }
                }
                continue;
            }

            header($name . ': ' . $value, true);
        }

        $vary = array_intersect_key($vary, array_unique(array_map('strtolower', $vary)));
        if ($vary !== []) {
            header('Vary: ' . (in_array('*', $vary, true) ? '*' : implode(', ', $vary)), true);
        }
    }

    /**
     * @return list<string>
     */
    private static function headerTokens(string $name): array
    {
        $tokens = [];
        foreach (headers_list() as $header) {
            if (stripos($header, $name . ':') !== 0) {
                continue;
            }

            foreach (explode(',', substr($header, strlen($name) + 1)) as $token) {
                $token = trim($token);
                if ($token !== '') {
                    $tokens[] = $token;
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param array<string, string> $headers
     */
    private static function wpResponse(mixed $body, int $status, array $headers): mixed
    {
        if (class_exists('WP_REST_Response')) {
            return new \WP_REST_Response($body, $status, $headers);
        }

        return $body;
    }
}
