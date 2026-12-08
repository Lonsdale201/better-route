<?php

declare(strict_types=1);

namespace BetterRoute\Tests;

use BetterRoute\Integration\Woo\StoreApiCartExtension;
use PHPUnit\Framework\TestCase;

final class StoreApiCartExtensionTest extends TestCase
{
    public function testRegistrationIsOptionalWithoutWooCommerce(): void
    {
        $read = static fn (): array => [];
        self::assertFalse(StoreApiCartExtension::register('fixture', $read, $read));
        self::assertFalse(StoreApiCartExtension::register('fixture', $read, $read, static function (): void {
        }));
    }
}
