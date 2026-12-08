<?php

declare(strict_types=1);

namespace BetterRoute\Integration\Woo;

use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use WP_Error;

final class StoreApiCartExtension
{
    /**
     * Register a cart response extension and, optionally, its cart update callback.
     *
     * @param callable(): array<string, mixed> $data
     * @param callable(): array<string, mixed> $schema
     * @param (callable(array<string, mixed>): void)|null $update
     * @return bool|WP_Error True on success, false if Store API is unavailable, or a registration error.
     */
    public static function register(string $namespace, callable $data, callable $schema, ?callable $update = null): bool|WP_Error
    {
        if (!function_exists('woocommerce_store_api_register_endpoint_data') || !class_exists(CartSchema::class)) {
            return false;
        }

        if (trim($namespace) === '' || $namespace === '0') {
            return new WP_Error('invalid_cart_extension_namespace', 'Provide a non-empty cart extension namespace.');
        }

        $definition = [
            'endpoint' => CartSchema::IDENTIFIER,
            'namespace' => $namespace,
            'data_callback' => $data,
            'schema_callback' => $schema,
        ];
        if ($update === null) {
            return woocommerce_store_api_register_endpoint_data($definition);
        }
        if (!function_exists('woocommerce_store_api_register_update_callback')) {
            return false;
        }
        $registered = woocommerce_store_api_register_endpoint_data($definition);
        if ($registered !== true) {
            return $registered;
        }

        return woocommerce_store_api_register_update_callback([
            'namespace' => $namespace,
            // Woo passes null when a shopper omits the optional data object.
            'callback' => static function (?array $data) use ($update): void {
                $update($data ?? []);
            },
        ]);
    }
}
