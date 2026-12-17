<?php

namespace App\Tests\Unit\EventListener;

use App\Entity\Camera;
use App\Entity\Photo;
use App\EventListener\PhotoExifListener;
use App\Repository\CameraRepository;
use App\Service\PhotoExifReader;
use App\Service\PhotoMetadataStripper;
use App\Tests\Support\Jpeg;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;

final class PhotoExifListenerTest extends TestCase
{
    private Filesystem $storage;
    private CameraRepository $cameras;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->storage = new Filesystem(new InMemoryFilesystemAdapter());
        $this->cameras = $this->createStub(CameraRepository::class);
        $this->entityManager = $this->createStub(EntityManagerInterface::class);
    }

    private function listener(?FilesystemOperator $storage = null): PhotoExifListener
    {
        $storage ??= $this->storage;

        return new PhotoExifListener(new PhotoExifReader($storage), $this->cameras, new PhotoMetadataStripper(), $storage);
    }

    private function persist(Photo $photo, ?FilesystemOperator $storage = null): void
    {
        $this->listener($storage)->prePersist($photo, new PrePersistEventArgs($photo, $this->entityManager));
    }

    private function upload(string $bytes): Photo
    {
        $this->storage->write('a.jpg', $bytes);

        return (new Photo())->setImageName('a.jpg');
    }

    public function testFillsInEverythingTheSiteShowsFromExif(): void
    {
        $photo = $this->upload(Jpeg::fromCamera());

        $this->persist($photo);

        self::assertSame('Canon EOS R6', $photo->getCamera()?->getName());
        self::assertSame('2024-05-17 14:03:22', $photo->getTakenAt()?->format('Y-m-d H:i:s'));
        self::assertSame('f/2.8', $photo->getAperture());
        self::assertSame('1/500s', $photo->getShutterSpeed());
        self::assertSame(400, $photo->getIso());
        self::assertSame('50mm', $photo->getFocalLength());
    }

    public function testCreatesAndPersistsANewCamera(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist')->with(self::callback(
            static fn (object $camera) => $camera instanceof Camera && 'Canon EOS R6' === $camera->getName() && 'canon-eos-r6' === $camera->getSlug(),
        ));
        $this->entityManager = $entityManager;

        $this->persist($this->upload(Jpeg::fromCamera()));
    }

    public function testReusesAnExistingCamera(): void
    {
        $existing = (new Camera())->setName('Canon EOS R6');
        $cameras = $this->createMock(CameraRepository::class);
        $cameras->expects(self::once())->method('findOneBy')->with(['name' => 'Canon EOS R6'])->willReturn($existing);
        $this->cameras = $cameras;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $this->entityManager = $entityManager;

        $photo = $this->upload(Jpeg::fromCamera());
        $this->persist($photo);

        self::assertSame($existing, $photo->getCamera());
    }

    public function testNeverOverridesACameraChosenByHand(): void
    {
        $chosen = (new Camera())->setName('Hand-picked');
        $cameras = $this->createMock(CameraRepository::class);
        $cameras->expects(self::never())->method('findOneBy');
        $this->cameras = $cameras;

        $photo = $this->upload(Jpeg::fromCamera())->setCamera($chosen);
        $this->persist($photo);

        self::assertSame($chosen, $photo->getCamera());
    }

    public function testNeverOverridesADateChosenByHand(): void
    {
        $chosen = new \DateTimeImmutable('2001-01-01 12:00:00');
        $photo = $this->upload(Jpeg::fromCamera())->setTakenAt($chosen);

        $this->persist($photo);

        self::assertSame($chosen, $photo->getTakenAt());
    }

    public function testLeavesCameraEmptyWhenExifHasNone(): void
    {
        $photo = $this->upload(Jpeg::withExif([], [Jpeg::F_NUMBER => [8, 1]]));

        $this->persist($photo);

        self::assertNull($photo->getCamera());
        self::assertNull($photo->getTakenAt());
        self::assertSame('f/8', $photo->getAperture());
        self::assertNull($photo->getIso());
    }

    public function testStripsTheStoredOriginalAndRecordsIt(): void
    {
        $original = Jpeg::withExif(
            [Jpeg::MAKE => 'Canon', Jpeg::MODEL => 'Canon EOS R6', Jpeg::ARTIST => 'OWNER-NAME'],
            [Jpeg::BODY_SERIAL => 'BODY-SN-5678'],
            [Jpeg::GPS_LATITUDE_REF => 'N', Jpeg::GPS_LATITUDE => [[51, 1], [30, 1], [0, 1]]],
        );
        $photo = $this->upload($original);

        $this->persist($photo);

        $stored = $this->storage->read('a.jpg');
        self::assertSame((new PhotoMetadataStripper())->strip($original), $stored);
        self::assertStringNotContainsString('OWNER-NAME', $stored);
        self::assertStringNotContainsString('BODY-SN-5678', $stored);
        self::assertArrayNotHasKey('GPSLatitude', Jpeg::readExif($stored));
        self::assertNotNull($photo->getMetadataStrippedAt());
    }

    public function testReadsExifBeforeStrippingIt(): void
    {
        $photo = $this->upload(Jpeg::fromCamera());

        $this->persist($photo);

        // The stored file has no camera left in it, so this can only have come from before.
        self::assertArrayNotHasKey('Make', Jpeg::readExif($this->storage->read('a.jpg')));
        self::assertNotNull($photo->getCamera());
    }

    public function testStillSavesThePhotoWhenTheStrippedFileCannotBeWritten(): void
    {
        $storage = $this->createStub(FilesystemOperator::class);
        $bytes = Jpeg::fromCamera();
        $storage->method('readStream')->willReturnCallback(static function () use ($bytes) {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $bytes);
            rewind($stream);

            return $stream;
        });
        $storage->method('read')->willReturn($bytes);
        $storage->method('write')->willThrowException(new \RuntimeException('read-only disk'));

        $photo = (new Photo())->setImageName('a.jpg');
        $this->persist($photo, $storage);

        self::assertSame('f/2.8', $photo->getAperture(), 'EXIF is still captured');
        self::assertNull($photo->getMetadataStrippedAt(), 'left for the backfill to retry');
    }

    public function testMarksAnAlreadyCleanFileAsStrippedWithoutRewritingIt(): void
    {
        $clean = (new PhotoMetadataStripper())->strip(Jpeg::fromCamera());
        $storage = $this->createMock(FilesystemOperator::class);
        $storage->method('readStream')->willReturnCallback(static function () use ($clean) {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $clean);
            rewind($stream);

            return $stream;
        });
        $storage->method('read')->willReturn($clean);
        $storage->expects(self::never())->method('write');

        $photo = (new Photo())->setImageName('a.jpg');
        $this->persist($photo, $storage);

        self::assertNotNull($photo->getMetadataStrippedAt());
    }

    public function testDoesNothingWithoutAnImage(): void
    {
        $photo = new Photo();

        $this->persist($photo);

        self::assertNull($photo->getCamera());
        self::assertNull($photo->getMetadataStrippedAt());
    }

    public function testDoesNothingWhenTheFileIsMissing(): void
    {
        $photo = (new Photo())->setImageName('gone.jpg');

        $this->persist($photo);

        self::assertNull($photo->getAperture());
        self::assertNull($photo->getMetadataStrippedAt());
    }

    public function testLeavesNonJpegUploadsAlone(): void
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $this->storage->write('a.png', $png);
        $photo = (new Photo())->setImageName('a.png');

        $this->persist($photo);

        self::assertSame($png, $this->storage->read('a.png'));
        self::assertNull($photo->getMetadataStrippedAt());
    }
}
