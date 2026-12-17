<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Photo;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\Jpeg;

final class SettingsBackfillTest extends AppWebTestCase
{
    private const RUN = '/admin/photos/backfill-settings/run';

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    /**
     * A photo uploaded before settings detection existed: the original
     * still has its EXIF, but the row has none of it.
     */
    private function legacyPhoto(?string $bytes = null): Photo
    {
        return $this->unprocessedPhoto($bytes ?? Jpeg::fromCamera());
    }

    public function testTheIndexCountsPhotosWithNoSettings(): void
    {
        $this->legacyPhoto();
        $this->photo(bytes: Jpeg::fromCamera());

        $crawler = $this->client->request('GET', '/admin/photos/backfill-settings');

        self::assertSame('1', $crawler->filter('body')->attr('data-missing'));
        self::assertSame('2', $crawler->filter('body')->attr('data-total'));
    }

    public function testFillsInSettingsFromTheOriginal(): void
    {
        $photo = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN);

        self::assertSame(['batchSize' => 1, 'succeeded' => 1, 'lastId' => $photo->getId()], $this->json());
        $photo = $this->reload(Photo::class, $photo->getId());
        self::assertSame(['f/2.8', '1/500s', 400, '50mm'], [$photo->getAperture(), $photo->getShutterSpeed(), $photo->getIso(), $photo->getFocalLength()]);
    }

    public function testNeverTouchesCameraOrDate(): void
    {
        $photo = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN);

        $photo = $this->reload(Photo::class, $photo->getId());
        self::assertNull($photo->getCamera(), 'those have a hand-edited form field');
        self::assertNull($photo->getTakenAt());
    }

    public function testMovesPastPhotosThatHaveNoSettingsToFind(): void
    {
        $noSettings = $this->legacyPhoto(Jpeg::plain());
        $after = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN, ['afterId' => '0']);
        self::assertSame($after->getId(), $this->json()['lastId']);

        $this->postFromAdmin(self::RUN, ['afterId' => (string) $this->json()['lastId']]);
        self::assertSame(0, $this->json()['batchSize'], 'no endless loop on the photo with nothing to find');
        self::assertNull($this->reload(Photo::class, $noSettings->getId())->getAperture());
    }

    public function testMissingModeSkipsPhotosThatAlreadyHaveSettings(): void
    {
        $done = $this->legacyPhoto()->setAperture('f/16');
        $this->em()->flush();

        $this->postFromAdmin(self::RUN);

        self::assertSame(0, $this->json()['batchSize']);
        self::assertSame('f/16', $this->reload(Photo::class, $done->getId())->getAperture());
    }

    public function testAllModeRedoesEveryPhoto(): void
    {
        $photo = $this->legacyPhoto()->setAperture('f/16');
        $this->em()->flush();

        $this->postFromAdmin(self::RUN, ['mode' => 'all']);

        self::assertSame(1, $this->json()['succeeded']);
        self::assertSame('f/2.8', $this->reload(Photo::class, $photo->getId())->getAperture());
    }

    public function testCountsPhotosWithoutAFileAsProcessedButNotSucceeded(): void
    {
        $photo = $this->photo();

        $this->postFromAdmin(self::RUN);

        self::assertSame(['batchSize' => 1, 'succeeded' => 0, 'lastId' => $photo->getId()], $this->json());
    }

    public function testRefusesACrossSiteRequest(): void
    {
        $this->legacyPhoto();

        $this->postFromAdmin(self::RUN, origin: 'https://evil.example');

        self::assertResponseStatusCodeSame(403);
    }
}
