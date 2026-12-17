<?php

namespace App\Tests\Integration;

use App\Tests\Support\AppKernelTestCase;
use Doctrine\ORM\Tools\SchemaValidator;

/**
 * The test database is built from the migrations (tests/bootstrap.php), so
 * this fails when an entity changes without a matching migration.
 */
final class DatabaseSchemaTest extends AppKernelTestCase
{
    public function testTheMappingIsValid(): void
    {
        self::assertSame([], (new SchemaValidator($this->em()))->validateMapping());
    }

    public function testTheMigrationsMatchTheEntities(): void
    {
        $differences = array_values(array_filter(
            (new SchemaValidator($this->em()))->getUpdateSchemaList(),
            static fn (string $sql) => !str_contains($sql, 'doctrine_migration_versions'),
        ));

        self::assertSame([], $differences, 'an entity changed without a migration: run php bin/console doctrine:migrations:diff');
    }
}
