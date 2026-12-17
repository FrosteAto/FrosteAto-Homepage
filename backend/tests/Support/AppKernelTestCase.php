<?php

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class AppKernelTestCase extends KernelTestCase
{
    use CreatesContent;

    protected function setUp(): void
    {
        self::bootKernel();
        StatefulCaches::clear(static::getContainer());
    }
}
