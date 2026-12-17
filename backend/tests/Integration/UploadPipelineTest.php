<?php

namespace App\Tests\Integration;

use App\Entity\Camera;
use App\Entity\MusicAlbum;
use App\Entity\Photo;
use App\Entity\Recipe;
use App\Tests\Support\AppKernelTestCase;
use App\Tests\Support\Jpeg;

/**
 * The Doctrine listeners as actually wired: what happens to a file between
 * upload and the public site.
 */
final class UploadPipelineTest extends AppKernelTestCase
{
    private static function leaky(int $orientation = 1): string
    {
        return Jpeg::withExif(
            [Jpeg::MAKE => 'Canon', Jpeg::MODEL => 'Canon EOS R6', Jpeg::ARTIST => 'OWNER-NAME', Jpeg::ORIENTATION => $orientation],
            [Jpeg::DATE_TIME_ORIGINAL => '2024:05:17 14:03:22', Jpeg::BODY_SERIAL => 'BODY-SN-5678'],
            [Jpeg::GPS_LATITUDE_REF => 'N', Jpeg::GPS_LATITUDE => [[51, 1], [30, 1], [0, 1]]],
        );
    }

    public function testTheThumbnailIsMadeFromTheStrippedOriginal(): void
    {
        // A small upright JPEG's thumbnail is a byte-for-byte copy of the
        // original, so stripping must run first or the copy leaks GPS.
        $photo = $this->photo(bytes: self::leaky());

        $thumbnail = $this->storage('photos_thumbnails.storage')->read($photo->getImageName());

        self::assertSame($this->storage('photos.storage')->read($photo->getImageName()), $thumbnail);
        self::assertArrayNotHasKey('GPSLatitude', Jpeg::readExif($thumbnail));
        self::assertStringNotContainsString('OWNER-NAME', $thumbnail);
    }

    public function testARotatedPhotoStaysRotatedEverywhere(): void
    {
        $photo = $this->photo(bytes: self::leaky(orientation: 6));

        $original = $this->storage('photos.storage')->read($photo->getImageName());
        $thumbnail = $this->storage('photos_thumbnails.storage')->read($photo->getImageName());

        self::assertSame(6, Jpeg::readExif($original)['Orientation'] ?? null, 'the original keeps its tag');
        self::assertSame('GRWB', Jpeg::corners($thumbnail), 'the thumbnail has the rotation baked in');
    }

    public function testEverythingIsSavedTogether(): void
    {
        $photo = $this->photo(bytes: self::leaky());

        $saved = $this->reload(Photo::class, $photo->getId());

        self::assertSame('Canon EOS R6', $saved->getCamera()?->getName());
        self::assertNotNull($saved->getCamera()->getId(), 'the new camera was saved too');
        self::assertSame('2024-05-17 14:03:22', $saved->getTakenAt()?->format('Y-m-d H:i:s'));
        self::assertNotNull($saved->getMetadataStrippedAt());
        self::assertNotNull($saved->getThumbnailGeneratedAt());
    }

    public function testPhotosFromTheSameCameraShareOneCamera(): void
    {
        $this->photo(bytes: self::leaky());
        $this->photo(bytes: self::leaky());

        self::assertCount(1, $this->em()->getRepository(Camera::class)->findAll());
    }

    public function testTheListenersOnlyRunOnFirstSave(): void
    {
        $photo = $this->photo(bytes: Jpeg::plain());
        $this->storage('photos.storage')->write('replaced.jpg', self::leaky());

        $photo->setImageName('replaced.jpg')->setTitle('Edited');
        $this->em()->flush();

        // Edits don't re-run EXIF/stripping; the backfill page exists for that.
        self::assertStringContainsString('OWNER-NAME', $this->storage('photos.storage')->read('replaced.jpg'));
    }

    public function testARecipePhotoIsStrippedWhenAddedAndWhenReplaced(): void
    {
        $this->storage('recipes.storage')->write('first.jpg', self::leaky());
        $recipe = $this->recipe()->setImageName('first.jpg');
        $this->em()->flush();
        self::assertStringNotContainsString('OWNER-NAME', $this->storage('recipes.storage')->read('first.jpg'));

        $this->storage('recipes.storage')->write('second.jpg', self::leaky());
        $recipe->setImageName('second.jpg');
        $this->em()->flush();
        self::assertStringNotContainsString('OWNER-NAME', $this->storage('recipes.storage')->read('second.jpg'));
    }

    public function testARecipeSavedWithItsPhotoIsStrippedOnCreate(): void
    {
        $this->storage('recipes.storage')->write('r.jpg', self::leaky());

        $this->save((new Recipe())->setTitle('Soup')->setIngredients('x')->setSteps('y')->setKcalPerServing(1)->setImageName('r.jpg'));

        self::assertStringNotContainsString('OWNER-NAME', $this->storage('recipes.storage')->read('r.jpg'));
    }

    public function testAMusicCoverIsStrippedWhenAddedAndWhenReplaced(): void
    {
        $this->storage('music_covers.storage')->write('a.jpg', self::leaky());
        $album = $this->save((new MusicAlbum())->setTitle('Debut')->setCoverImageName('a.jpg'));
        self::assertStringNotContainsString('OWNER-NAME', $this->storage('music_covers.storage')->read('a.jpg'));

        $this->storage('music_covers.storage')->write('b.jpg', self::leaky());
        $album->setCoverImageName('b.jpg');
        $this->em()->flush();
        self::assertStringNotContainsString('OWNER-NAME', $this->storage('music_covers.storage')->read('b.jpg'));
    }

    public function testAMissingFileNeverBlocksSaving(): void
    {
        $photo = $this->photo(imageName: 'not-there.jpg');
        $recipe = $this->recipe()->setImageName('not-there.jpg');
        $this->em()->flush();

        self::assertNotNull($this->reload(Photo::class, $photo->getId()));
        self::assertNotNull($this->reload(Recipe::class, $recipe->getId()));
    }
}
