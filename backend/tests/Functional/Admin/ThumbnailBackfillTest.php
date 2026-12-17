<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Photo;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\Jpeg;

final class ThumbnailBackfillTest extends AppWebTestCase
{
    private const RUN = '/admin/photos/backfill-thumbnails/run';

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    /**
     * A photo from before thumbnails existed: a file, but no thumbnail.
     */
    private function legacyPhoto(?string $bytes = null): Photo
    {
        return $this->unprocessedPhoto($bytes ?? Jpeg::plain());
    }

    public function testTheIndexCountsWhatIsMissing(): void
    {
        $this->legacyPhoto();
        $this->legacyPhoto();
        $this->photo(bytes: Jpeg::plain());

        $crawler = $this->client->request('GET', '/admin/photos/backfill-thumbnails');

        self::assertSame('2', $crawler->filter('body')->attr('data-missing'));
        self::assertSame('3', $crawler->filter('body')->attr('data-total'));
    }

    public function testGeneratesMissingThumbnails(): void
    {
        $photo = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN);

        self::assertSame(['batchSize' => 1, 'succeeded' => 1, 'lastId' => $photo->getId()], $this->json());
        self::assertNotNull($this->reload(Photo::class, $photo->getId())->getThumbnailGeneratedAt());
        self::assertTrue($this->storage('photos_thumbnails.storage')->fileExists($photo->getImageName()));
    }

    public function testLeavesFailuresForLater(): void
    {
        $broken = $this->photo(imageName: 'missing.jpg');
        $fine = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN);

        self::assertSame(['batchSize' => 2, 'succeeded' => 1, 'lastId' => $fine->getId()], $this->json());
        self::assertNull($this->reload(Photo::class, $broken->getId())->getThumbnailGeneratedAt());
    }

    public function testSkipsPhotosWithoutAFile(): void
    {
        $this->photo();

        $this->postFromAdmin(self::RUN);

        self::assertSame(1, $this->json()['batchSize']);
        self::assertSame(0, $this->json()['succeeded']);
    }

    public function testWorksInBatchesOfTwenty(): void
    {
        for ($i = 0; $i < 22; ++$i) {
            $this->legacyPhoto();
        }

        $this->postFromAdmin(self::RUN);
        self::assertSame(20, $this->json()['batchSize']);

        $this->postFromAdmin(self::RUN);
        self::assertSame(2, $this->json()['batchSize']);

        $this->postFromAdmin(self::RUN);
        self::assertSame(0, $this->json()['batchSize'], 'the page stops on an empty batch');
    }

    public function testRegenerateAllRedoesExistingThumbnailsPageByPage(): void
    {
        $first = $this->photo(bytes: Jpeg::plain());
        $second = $this->photo(bytes: Jpeg::plain());
        $this->storage('photos_thumbnails.storage')->write($first->getImageName(), 'stale');

        $this->postFromAdmin(self::RUN, ['mode' => 'all', 'afterId' => '0']);
        self::assertSame(['batchSize' => 2, 'succeeded' => 2, 'lastId' => $second->getId()], $this->json());
        self::assertNotSame('stale', $this->storage('photos_thumbnails.storage')->read($first->getImageName()));

        $this->postFromAdmin(self::RUN, ['mode' => 'all', 'afterId' => (string) $first->getId()]);
        self::assertSame(['batchSize' => 1, 'succeeded' => 1, 'lastId' => $second->getId()], $this->json());

        $this->postFromAdmin(self::RUN, ['mode' => 'all', 'afterId' => (string) $second->getId()]);
        self::assertSame(0, $this->json()['batchSize']);
    }

    public function testRefusesACrossSiteRequest(): void
    {
        $photo = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN, origin: 'https://evil.example');

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->reload(Photo::class, $photo->getId())->getThumbnailGeneratedAt());
    }
}
