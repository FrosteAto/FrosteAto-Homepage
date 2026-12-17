<?php

namespace App\Tests\Functional\Admin;

use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\Jpeg;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every admin screen renders, with real data in it.
 */
final class DashboardTest extends AppWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testTheDashboardOpensOnPhotos(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/admin/photo');
    }

    public function testTheMenuLinksToEverySection(): void
    {
        $crawler = $this->client->request('GET', '/admin/photo');

        $links = $crawler->filter('nav a, .menu a, aside a')->each(static fn ($a) => trim($a->text()));
        foreach (['Photos', 'Bulk Upload', 'Generate Thumbnails', 'Strip Private Metadata', 'Backfill Camera Settings', 'Albums', 'Tags', 'Cameras', 'Lenses', 'Blog Posts', 'Recipes', 'Recipe Categories', 'Music Albums'] as $label) {
            self::assertContains($label, $links);
        }
    }

    public function testUsesTheSiteThemeAndTitle(): void
    {
        $crawler = $this->client->request('GET', '/admin/photo');

        self::assertStringContainsString('frosteato.com admin', $crawler->filter('body')->text());
        self::assertGreaterThan(0, $crawler->filter('link[href*="admin/theme.css"]')->count());
    }

    private function seed(): array
    {
        $lens = $this->lens();
        $album = $this->album('Kyoto', new \DateTimeImmutable('2024-04-01'), $lens);
        $photo = $this->photo('Gion', $album, [$this->tag('street')], Jpeg::fromCamera(), featured: true);
        $album->setCoverPhoto($photo);
        $category = $this->recipeCategory();
        $recipe = $this->recipe(category: $category)->setImageName('r.jpg');
        $music = $this->musicAlbum('Debut', 'https://example.bandcamp.com/album/debut');
        $this->em()->flush();

        return [
            'photo' => $photo->getId(),
            'album' => $album->getId(),
            'tag' => $photo->getTags()->first()->getId(),
            'camera' => $photo->getCamera()->getId(),
            'lens' => $lens->getId(),
            'post' => $this->post()->getId(),
            'recipe' => $recipe->getId(),
            'recipe-category' => $category->getId(),
            'music-album' => $music->getId(),
        ];
    }

    public static function sections(): iterable
    {
        foreach (['photo', 'album', 'tag', 'camera', 'lens', 'post', 'recipe', 'recipe-category', 'music-album'] as $section) {
            yield $section => [$section];
        }
    }

    #[DataProvider('sections')]
    public function testEveryCrudScreenRenders(string $section): void
    {
        $id = $this->seed()[$section];

        foreach (["/admin/$section", "/admin/$section/new", "/admin/$section/$id", "/admin/$section/$id/edit"] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testAlbumsLinkToTheirPhotoManager(): void
    {
        $id = $this->seed()['album'];

        $crawler = $this->client->request('GET', '/admin/album');

        self::assertGreaterThan(0, $crawler->filter("a[href$=\"/admin/albums/$id/photos\"]")->count());
    }

    #[DataProvider('customPages')]
    public function testEveryCustomPageRenders(string $url): void
    {
        $this->seed();

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public static function customPages(): iterable
    {
        yield 'bulk upload' => ['/admin/photos/bulk-upload'];
        yield 'thumbnail backfill' => ['/admin/photos/backfill-thumbnails'];
        yield 'settings backfill' => ['/admin/photos/backfill-settings'];
        yield 'metadata backfill' => ['/admin/photos/backfill-gps'];
    }
}
