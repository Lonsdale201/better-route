<?php

declare(strict_types=1);

namespace BetterRoute\Router;

final readonly class RouteDefinition
{
    /**
     * @param list<mixed> $middlewares
     * @param array<string, mixed> $args
     * @param array<string, mixed> $meta
     * @param bool|array{fields?: bool, embed?: bool, links?: bool}|null $dataProcessing
     */
    public function __construct(
        public readonly string $method,
        public readonly string $uri,
        public readonly mixed $handler,
        public readonly array $middlewares = [],
        public readonly array $args = [],
        public readonly mixed $permissionCallback = null,
        public readonly array $meta = [],
        public readonly bool|array|null $dataProcessing = null
    ) {
    }

    /** @param array<string, mixed> $properties */
    public function __unserialize(array $properties): void
    {
        // Serialized public properties match the named constructor arguments.
        // Its defaults also apply to route caches written by earlier versions.
        $this->__construct(...$properties);
    }

    /**
     * @param list<mixed> $middlewares
     */
    public function withMiddlewares(array $middlewares): self
    {
        return new self(
            method: $this->method,
            uri: $this->uri,
            handler: $this->handler,
            middlewares: $middlewares,
            args: $this->args,
            permissionCallback: $this->permissionCallback,
            meta: $this->meta,
            dataProcessing: $this->dataProcessing
        );
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function withMeta(array $meta): self
    {
        return new self(
            method: $this->method,
            uri: $this->uri,
            handler: $this->handler,
            middlewares: $this->middlewares,
            args: $this->args,
            permissionCallback: $this->permissionCallback,
            meta: $meta,
            dataProcessing: $this->dataProcessing
        );
    }

    /**
     * @param array<string, mixed> $args
     */
    public function withArgs(array $args): self
    {
        return new self(
            method: $this->method,
            uri: $this->uri,
            handler: $this->handler,
            middlewares: $this->middlewares,
            args: $args,
            permissionCallback: $this->permissionCallback,
            meta: $this->meta,
            dataProcessing: $this->dataProcessing
        );
    }

    /** @param bool|array{fields?: bool, embed?: bool, links?: bool} $settings */
    public function withDataProcessing(bool|array $settings): self
    {
        return new self(
            method: $this->method,
            uri: $this->uri,
            handler: $this->handler,
            middlewares: $this->middlewares,
            args: $this->args,
            permissionCallback: $this->permissionCallback,
            meta: $this->meta,
            dataProcessing: $settings
        );
    }

    public function withPermissionCallback(callable $permissionCallback): self
    {
        return new self(
            method: $this->method,
            uri: $this->uri,
            handler: $this->handler,
            middlewares: $this->middlewares,
            args: $this->args,
            permissionCallback: $permissionCallback,
            meta: $this->meta,
            dataProcessing: $this->dataProcessing
        );
    }
}
