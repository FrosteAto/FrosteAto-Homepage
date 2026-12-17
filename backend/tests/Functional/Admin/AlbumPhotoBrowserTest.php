<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Album;
use App\Entity\Photo;
use App\Tests\Support\AppWebTestCase;

final class AlbumPhotoBrowserTest extends AppWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testListsTheAlbumsPhotosNewestShotFirst(): void
    {
        $album = $this->album();
        $this->photo('Shot 2023', $album)->setTakenAt(new \DateTimeImmutable('2023-06-01'));
        $this->photo('Shot 2024', $album)->setTakenAt(new \DateTimeImmutable('2024-06-01'));
        $this->photo('Shot 2022', $album)->setTakenAt(new \DateTimeImmutable('2022-06-01'));
        $this->photo('Elsewhere', $this->album('Other'));
        $this->em()->flush();
        $this->em()->clear();

        $crawler = $this->client->request('GET', '/admin/albums/'.$album->getId().'/photos');

        self::assertResponseIsSuccessful();
        $text = $crawler->filter('body')->text();
        self::assertStringNotContainsString('Elsewhere', $text);
        self::assertLessThan(strpos($text, 'Shot 2023'), strpos($text, 'Shot 2024'));
        self::assertLessThan(strpos($text, 'Shot 2022'), strpos($text, 'Shot 2023'));
    }

    public function testAPhotoWithoutADateSortsByUploadTime(): void
    {
        $album = $this->album();
        $this->photo('Old upload, no date', $album)->setTakenAt(null);
        $this->photo('Shot in 2001', $album)->setTakenAt(new \DateTimeImmutable('2001-01-01'));
        $this->em()->flush();
        $this->em()->clear();

        $text = $this->client->request('GET', '/admin/albums/'.$album->getId().'/photos')->filter('body')->text();

        self::assertLessThan(strpos($text, 'Shot in 2001'), strpos($text, 'Old upload, no date'));
    }

    public function testAnUnknownAlbumIs404(): void
    {
        $this->client->request('GET', '/admin/albums/999999/photos');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTogglesFeaturedOnAndOff(): void
    {
        $photo = $this->photo();

        $this->postFromAdmin('/admin/photos/'.$photo->getId().'/toggle-featured');
        self::assertResponseIsSuccessful();
        self::assertSame(['featured' => true], $this->json());
        self::assertTrue($this->reload(Photo::class, $photo->getId())->isFeatured());

        $this->postFromAdmin('/admin/photos/'.$photo->getId().'/toggle-featured');
        self::assertSame(['featured' => false], $this->json());
        self::assertFalse($this->reload(Photo::class, $photo->getId())->isFeatured());
    }

    public function testSetsReplacesAndClearsTheCover(): void
    {
        $album = $this->album();
        $first = $this->photo('First', $album);
        $second = $this->photo('Second', $album);
        $url = fn (Photo $p) => '/admin/albums/'.$album->getId().'/set-cover-photo/'.$p->getId();

        $this->postFromAdmin($url($first));
        self::assertSame(['coverPhotoId' => $first->getId()], $this->json());

        $this->postFromAdmin($url($second));
        self::assertSame(['coverPhotoId' => $second->getId()], $this->json());
        self::assertSame($second->getId(), $this->reload(Album::class, $album->getId())->getCoverPhoto()?->getId());

        $this->postFromAdmin($url($second));
        self::assertSame(['coverPhotoId' => null], $this->json());
        self::assertNull($this->reload(Album::class, $album->getId())->getCoverPhoto());
    }

    public function testUnknownIdsAre404(): void
    {
        $album = $this->album();
        $photo = $this->photo();

        $this->postFromAdmin('/admin/photos/999999/toggle-featured');
        self::assertResponseStatusCodeSame(404);

        $this->postFromAdmin('/admin/albums/999999/set-cover-photo/'.$photo->getId());
        self::assertResponseStatusCodeSame(404);

        $this->postFromAdmin('/admin/albums/'.$album->getId().'/set-cover-photo/999999');
        self::assertResponseStatusCodeSame(404);
    }

    public function testRefusesACrossSiteRequest(): void
    {
        $photo = $this->photo();

        $this->postFromAdmin('/admin/photos/'.$photo->getId().'/toggle-featured', origin: 'https://evil.example');

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reload(Photo::class, $photo->getId())->isFeatured());
    }

    public function testRefusesARequestWithoutAToken(): void
    {
        $album = $this->album();
        $photo = $this->photo();

        $this->client->request('POST', '/admin/albums/'.$album->getId().'/set-cover-photo/'.$photo->getId(), [], [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->reload(Album::class, $album->getId())->getCoverPhoto());
    }

    public function testRefusesARequestWithNoOriginAtAll(): void
    {
        $photo = $this->photo();

        $this->client->request('POST', '/admin/photos/'.$photo->getId().'/toggle-featured', ['_token' => 'csrf-token']);

        self::assertResponseStatusCodeSame(403);
    }
}
