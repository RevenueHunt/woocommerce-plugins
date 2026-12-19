<?php

namespace RevenueHunt\PRQ\Tests;

use Brain\Monkey;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

abstract class TestCase extends PHPUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        // Default to an existing V1 shop without a V2 connection. Tests can override.
        Monkey\Functions\when('get_option')->justReturn(false);
    }

    protected function tearDown(): void
    {
        // Count Brain Monkey / Mockery expectations as PHPUnit assertions so
        // expectation-only tests aren't flagged "risky" under failOnRisky.
        $container = \Mockery::getContainer();
        if ($container !== null) {
            $this->addToAssertionCount($container->mockery_getExpectationCount());
        }
        Monkey\tearDown();
        // keep $_SERVER clean between tests
        unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);
        parent::tearDown();
    }
}
