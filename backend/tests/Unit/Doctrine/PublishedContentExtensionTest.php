<?php

namespace App\Tests\Unit\Doctrine;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use App\Doctrine\PublishedContentExtension;
use App\Entity\Album;
use App\Entity\Photo;
use App\Entity\Post;
use App\Entity\Recipe;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class PublishedContentExtensionTest extends TestCase
{
    private function extension(bool $isAdmin): PublishedContentExtension
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $role) => $isAdmin && 'ROLE_ADMIN' === $role);

        return new PublishedContentExtension($security);
    }

    private function queryBuilder(string $class): QueryBuilder
    {
        return (new QueryBuilder($this->createStub(EntityManagerInterface::class)))->select('o')->from($class, 'o');
    }

    private function apply(PublishedContentExtension $extension, QueryBuilder $qb, string $class, bool $item): void
    {
        $names = $this->createStub(QueryNameGeneratorInterface::class);
        $item
            ? $extension->applyToItem($qb, $names, $class, ['id' => 1])
            : $extension->applyToCollection($qb, $names, $class);
    }

    public static function publishables(): iterable
    {
        foreach ([Post::class, Recipe::class] as $class) {
            yield "$class collection" => [$class, false];
            yield "$class item" => [$class, true];
        }
    }

    #[DataProvider('publishables')]
    public function testHidesDraftsAndFuturePostsFromVisitors(string $class, bool $item): void
    {
        $qb = $this->queryBuilder($class);
        $before = new \DateTimeImmutable();

        $this->apply($this->extension(false), $qb, $class, $item);

        self::assertStringContainsString('o.publishedAt IS NOT NULL AND o.publishedAt <= :now', $qb->getDQL());
        $now = $qb->getParameter('now')?->getValue();
        self::assertInstanceOf(\DateTimeImmutable::class, $now);
        self::assertGreaterThanOrEqual($before, $now);
    }

    #[DataProvider('publishables')]
    public function testShowsEverythingToAnAdmin(string $class, bool $item): void
    {
        $qb = $this->queryBuilder($class);

        $this->apply($this->extension(true), $qb, $class, $item);

        self::assertStringNotContainsString('publishedAt', $qb->getDQL());
    }

    public function testUsesTheQuerysOwnRootAlias(): void
    {
        $qb = (new QueryBuilder($this->createStub(EntityManagerInterface::class)))->select('p')->from(Post::class, 'p');

        $this->apply($this->extension(false), $qb, Post::class, false);

        self::assertStringContainsString('p.publishedAt IS NOT NULL AND p.publishedAt <= :now', $qb->getDQL());
    }

    public function testLeavesOtherResourcesAlone(): void
    {
        foreach ([Photo::class, Album::class] as $class) {
            $qb = $this->queryBuilder($class);

            $this->apply($this->extension(false), $qb, $class, false);

            self::assertNull($qb->getDQLPart('where'), $class);
        }
    }
}
