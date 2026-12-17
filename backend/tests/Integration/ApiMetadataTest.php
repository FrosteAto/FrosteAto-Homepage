<?php

namespace App\Tests\Integration;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use App\Entity\User;
use App\Tests\Support\AppKernelTestCase;

/**
 * Reads API Platform's own view of the API, so an entity added later with
 * a bare #[ApiResource] (which means full read/write) fails here.
 */
final class ApiMetadataTest extends AppKernelTestCase
{
    /**
     * @return list<class-string>
     */
    private function resourceClasses(): array
    {
        $names = static::getContainer()->get(ResourceNameCollectionFactoryInterface::class)->create();

        return iterator_to_array($names, false);
    }

    public function testEveryOperationIsARead(): void
    {
        $metadata = static::getContainer()->get(ResourceMetadataCollectionFactoryInterface::class);
        $writes = [];

        foreach ($this->resourceClasses() as $class) {
            foreach ($metadata->create($class) as $resource) {
                foreach ($resource->getOperations() ?? [] as $name => $operation) {
                    if ($operation instanceof HttpOperation && !\in_array($operation->getMethod(), ['GET', 'HEAD'], true)) {
                        $writes[] = "$class: {$operation->getMethod()} ($name)";
                    }
                }
            }
        }

        self::assertSame([], $writes);
    }

    public function testUsersAreNotAnApiResource(): void
    {
        self::assertNotContains(User::class, $this->resourceClasses());
        self::assertGreaterThanOrEqual(9, \count($this->resourceClasses()));
    }
}
