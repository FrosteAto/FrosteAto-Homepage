<?php

namespace App\Tests\Functional\Api;

use App\Entity\Post;
use App\Entity\Recipe;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Drafts (no publishedAt) and scheduled items (publishedAt in the future)
 * must never reach the public site, by list, by slug or by id.
 */
final class PublishedContentApiTest extends ApiTestCase
{
    public static function kinds(): iterable
    {
        yield 'posts' => ['post', 'posts'];
        yield 'recipes' => ['recipe', 'recipes'];
    }

    private function make(string $kind, string $title, ?\DateTimeImmutable $publishedAt): Post|Recipe
    {
        return $this->{$kind}($title, $publishedAt);
    }

    #[DataProvider('kinds')]
    public function testListsOnlyPublishedItems(string $kind, string $resource): void
    {
        $this->make($kind, 'Published', new \DateTimeImmutable('-1 hour'));
        $this->make($kind, 'Draft', null);
        $this->make($kind, 'Scheduled', new \DateTimeImmutable('+1 day'));

        self::assertSame(['Published'], $this->column("/api/$resource", 'title'));
        self::assertSame(1, $this->get("/api/$resource")['totalItems']);
    }

    #[DataProvider('kinds')]
    public function testHidesADraftById(string $kind, string $resource): void
    {
        $draft = $this->make($kind, 'Draft', null);

        $this->get("/api/$resource/".$draft->getId(), 404);
    }

    #[DataProvider('kinds')]
    public function testHidesAScheduledItemById(string $kind, string $resource): void
    {
        $scheduled = $this->make($kind, 'Scheduled', new \DateTimeImmutable('+1 minute'));

        $this->get("/api/$resource/".$scheduled->getId(), 404);
    }

    #[DataProvider('kinds')]
    public function testHidesADraftBySlug(string $kind, string $resource): void
    {
        $this->make($kind, 'Secret Plans', null);

        self::assertSame([], $this->members("/api/$resource?slug=secret-plans"));
    }

    #[DataProvider('kinds')]
    public function testShowsAPublishedItemById(string $kind, string $resource): void
    {
        $item = $this->make($kind, 'Out Now', new \DateTimeImmutable('-1 second'));

        self::assertSame('Out Now', $this->get("/api/$resource/".$item->getId())['title']);
    }

    #[DataProvider('kinds')]
    public function testFindsAPublishedItemBySlug(string $kind, string $resource): void
    {
        $this->make($kind, 'Out Now', new \DateTimeImmutable('-1 day'));
        $this->make($kind, 'Something Else', new \DateTimeImmutable('-1 day'));

        self::assertSame(['out-now'], $this->column("/api/$resource?slug=out-now", 'slug'));
    }

    #[DataProvider('kinds')]
    public function testListsNewestFirst(string $kind, string $resource): void
    {
        $this->make($kind, 'Middle', new \DateTimeImmutable('-2 days'));
        $this->make($kind, 'Newest', new \DateTimeImmutable('-1 day'));
        $this->make($kind, 'Oldest', new \DateTimeImmutable('-3 days'));

        self::assertSame(['Newest', 'Middle', 'Oldest'], $this->column("/api/$resource", 'title'));
    }
}
