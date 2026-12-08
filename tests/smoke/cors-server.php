<?php

declare(strict_types=1);

use BetterRoute\Middleware\Cors\CorsMiddleware;
use BetterRoute\Middleware\Cors\CorsPolicy;
use BetterRoute\Router\Router;

// Router for the disposable CLI web server used by cors-http.py.
if (PHP_SAPI !== 'cli-server' || !getenv('BR_CORS_WP_PATH')) {
    exit;
}
if ($_SERVER['REQUEST_URI'] === '/ready') {
    echo 'ready';
    return;
}

require getenv('BR_CORS_WP_PATH') . '/wp-load.php';
require dirname(__DIR__, 2) . '/vendor/autoload.php';

add_action('rest_api_init', static function (): void {
    $router = Router::make('br-smoke', 'v1');
    foreach (['get' => 'reader', 'post' => 'writer'] as $verb => $client) {
        $policy = new CorsPolicy(["https://$client.example"], [strtoupper($verb), 'OPTIONS']);
        $router->$verb('/item', static fn (): array => ['ok' => true])
            ->publicRoute()->middleware([new CorsMiddleware($policy)]);
    }
    register_rest_route('br-smoke/v1', '/mixed/fixed', [
        'methods' => 'GET', 'callback' => static fn (): array => ['ok' => true],
        'permission_callback' => '__return_true',
    ]);
    foreach ([
        '/overlap/fixed' => 'reader',
        '/overlap/(?P<slug>[a-z]+)' => 'writer',
        '/mixed/(?P<slug>[a-z]+)' => 'writer',
    ] as $path => $client) {
        $router->get($path, static fn (): array => ['ok' => true])->publicRoute()
            ->middleware([new CorsMiddleware(new CorsPolicy(["https://$client.example"], ['GET', 'OPTIONS']))]);
    }
    $router->get('/legacy', static fn (): array => ['ok' => true])->publicRoute();
    (new CorsMiddleware(new CorsPolicy(['https://reader.example'], ['GET', 'OPTIONS'])))
        ->registerWordPressRoute('br-smoke/v1', '/legacy');
    $router->get('/plain', static fn (): array => ['ok' => true, 'extra' => 1])->publicRoute();
    $router->post('/manual', static fn (): array => ['ok' => true])->publicRoute();
    $router->options('/manual', static fn (): array => [])->publicRoute()
        ->middleware([new CorsMiddleware(new CorsPolicy(['https://writer.example'], ['POST', 'HEAD']))]);
    $router->register();
});
add_filter('rest_post_dispatch', static function ($response, $server, $request) {
    if ($request->get_param('policy') === 'explicit') {
        $response->header('Access-Control-Allow-Methods', 'GET');
    }
    return $response;
}, 10, 3);
add_filter('rest_allowed_cors_methods', static function (array $methods, ?WP_REST_Request $request): array {
    header('X-Fixture-Filter-Calls: ' . did_filter('rest_allowed_cors_methods'));

    return match ($request?->get_param('policy')) {
        'narrow' => ['GET'],
        'empty' => [],
        'expand' => ['GET', 'POST', 'DELETE', 'OPTIONS'],
        default => $methods,
    };
}, 10, 2);
header('Vary: Accept-Language');
header('X-Fixture-Core: ' . get_bloginfo('version'));
rest_get_server()->serve_request('/br-smoke/v1' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
