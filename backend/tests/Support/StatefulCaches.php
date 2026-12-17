<?php

namespace App\Tests\Support;

use Psr\Container\ContainerInterface;

/**
 * Rate-limiter counters and used 2FA codes live in cache pools that outlive
 * a single test (and a kernel reboot). Every test starts from zero.
 */
final class StatefulCaches
{
    public static function clear(ContainerInterface $container): void
    {
        foreach (['cache.rate_limiter', 'cache.app'] as $pool) {
            $container->get($pool)->clear();
        }
    }
}
