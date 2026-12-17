<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Photo;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\Jpeg;

/**
 * "Strip Private Metadata": cleans originals uploaded before stripping
 * existed, without losing anything the site shows.
 */
final class MetadataStripBackfillTest extends AppWebTestCase
{
    private const RUN = '/admin/photos/backfill-gps/run';

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    private static function leaky(): string
    {
        return Jpeg::withExif(
            [Jpeg::MAKE => 'Canon', Jpeg::MODEL => 'Canon EOS R6', Jpeg::ARTIST => 'OWNER-NAME'],
            [
                Jpeg::DATE_TIME_ORIGINAL => '2019:07:04 18:30:00',
                Jpeg::F_NUMBER => [56, 10],
                Jpeg::EXPOSURE_TIME => [1, 250],
                Jpeg::ISO => 200,
                Jpeg::FOCAL_LENGTH => [35, 1],
                Jpeg::BODY_SERIAL => 'BODY-SN-5678',
            ],
            [Jpeg::GPS_LATITUDE_REF => 'N', Jpeg::GPS_LATITUDE => [[51, 1], [30, 1], [0, 1]]],
        );
    }

    /**
     * Saved straight to storage, skipping the upload listeners, as if
     * uploaded before they existed.
     */
    private function legacyPhoto(?string $bytes = null): Photo
    {
        return $this->unprocessedPhoto($bytes ?? self::leaky());
    }

    private function storedOriginal(Photo $photo): string
    {
        return $this->storage('photos.storage')->read($photo->getImageName());
    }

    public function testTheIndexCountsUnstrippedPhotos(): void
    {
        $this->legacyPhoto();
        $this->photo(bytes: self::leaky());

        $crawler = $this->client->request('GET', '/admin/photos/backfill-gps');

        self::assertSame('1', $crawler->filter('body')->attr('data-missing'));
        self::assertSame('2', $crawler->filter('body')->attr('data-total'));
    }

    public function testStripsTheOriginalAndMarksItDone(): void
    {
        $photo = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN);

        self::assertSame(['batchSize' => 1, 'succeeded' => 1, 'lastId' => $photo->getId()], $this->json());
        $original = $this->storedOriginal($photo);
        self::assertArrayNotHasKey('GPSLatitude', Jpeg::readExif($original));
        self::assertStringNotContainsString('OWNER-NAME', $original);
        self::assertStringNotContainsString('BODY-SN-5678', $original);
        self::assertNotNull($this->reload(Photo::class, $photo->getId())->getMetadataStrippedAt());
    }

    public function testCopiesOutTheDateAndSettingsFirst(): void
    {
        $photo = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN);

        $photo = $this->reload(Photo::class, $photo->getId());
        self::assertSame('2019-07-04 18:30:00', $photo->getTakenAt()?->format('Y-m-d H:i:s'));
        self::assertSame(['f/5.6', '1/250s', 200, '35mm'], [$photo->getAperture(), $photo->getShutterSpeed(), $photo->getIso(), $photo->getFocalLength()]);
    }

    public function testNeverOverwritesValuesThatAreAlreadySet(): void
    {
        $photo = $this->legacyPhoto()->setTakenAt(new \DateTimeImmutable('2000-01-01 00:00:00'))->setIso(6400);
        $this->em()->flush();

        $this->postFromAdmin(self::RUN);

        $photo = $this->reload(Photo::class, $photo->getId());
        self::assertSame('2000-01-01', $photo->getTakenAt()?->format('Y-m-d'));
        self::assertSame(6400, $photo->getIso());
        self::assertNull($photo->getAperture(), 'settings are filled only when all four are empty');
    }

    public function testRefreshesAThumbnailCopiedFromTheLeakyOriginal(): void
    {
        $photo = $this->legacyPhoto();
        $this->storage('photos_thumbnails.storage')->write($photo->getImageName(), self::leaky());
        $photo->setThumbnailGeneratedAt(new \DateTimeImmutable('-1 year'));
        $this->em()->flush();

        $this->postFromAdmin(self::RUN);

        $thumbnail = $this->storage('photos_thumbnails.storage')->read($photo->getImageName());
        self::assertArrayNotHasKey('GPSLatitude', Jpeg::readExif($thumbnail));
        self::assertStringNotContainsString('OWNER-NAME', $thumbnail);
        self::assertGreaterThan(new \DateTimeImmutable('-1 hour'), $this->reload(Photo::class, $photo->getId())->getThumbnailGeneratedAt());
    }

    public function testIsNotMarkedDoneWhileALeakyThumbnailIsStillLive(): void
    {
        // The thumbnail is due a refresh but the original can't be decoded
        // into one: the photo must stay on the to-do list.
        $photo = $this->legacyPhoto('not decodable as an image');
        $photo->setThumbnailGeneratedAt(new \DateTimeImmutable('-1 year'));
        $this->em()->flush();

        $this->postFromAdmin(self::RUN);

        self::assertSame(0, $this->json()['succeeded']);
        self::assertNull($this->reload(Photo::class, $photo->getId())->getMetadataStrippedAt());
    }

    public function testLeavesAMissingFileForLater(): void
    {
        $photo = $this->photo(imageName: 'gone.jpg');

        $this->postFromAdmin(self::RUN);

        self::assertSame(['batchSize' => 1, 'succeeded' => 0, 'lastId' => $photo->getId()], $this->json());
        self::assertNull($this->reload(Photo::class, $photo->getId())->getMetadataStrippedAt());
    }

    public function testMissingModeSkipsPhotosAlreadyDone(): void
    {
        $this->photo(bytes: self::leaky());

        $this->postFromAdmin(self::RUN);

        self::assertSame(0, $this->json()['batchSize']);
    }

    public function testAllModeRestripsEverythingPageByPage(): void
    {
        $first = $this->photo(bytes: Jpeg::plain());
        $second = $this->photo(bytes: Jpeg::plain());
        // A stripper fix would find something the old one missed.
        $this->storage('photos.storage')->write($second->getImageName(), self::leaky());

        $this->postFromAdmin(self::RUN, ['mode' => 'all', 'afterId' => (string) $first->getId()]);

        self::assertSame(['batchSize' => 1, 'succeeded' => 1, 'lastId' => $second->getId()], $this->json());
        self::assertStringNotContainsString('OWNER-NAME', $this->storedOriginal($second));
    }

    public function testRefusesACrossSiteRequest(): void
    {
        $photo = $this->legacyPhoto();

        $this->postFromAdmin(self::RUN, origin: 'https://evil.example');

        self::assertResponseStatusCodeSame(403);
        self::assertStringContainsString('OWNER-NAME', $this->storedOriginal($photo));
    }
}
