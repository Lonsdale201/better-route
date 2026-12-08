<?php

declare(strict_types=1);

namespace BetterRoute\Middleware;

/** @internal Used when a WordPress integration needs to identify the exact registered handler. */
interface WordPressEndpointMiddlewareInterface extends WordPressRouteMiddlewareInterface
{
    public function registerWordPressEndpoint(string $namespace, string $route, \Closure $callback): void;
}
