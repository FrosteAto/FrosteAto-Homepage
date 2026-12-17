<?php

namespace App\Tests\Unit\EventListener;

use App\Entity\Photo;
use App\EventListener\PhotoThumbnailListener;
use App\Service\PhotoThumbnailGenerator;
use App\Tests\Support\Jpeg;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;

final class PhotoThumbnailListenerTest extends TestCase
{
    private Filesystem $originals;
    private Filesystem $thumbnails;
    private PhotoThumbnailListener $listener;

    protected function setUp(): void
    {
        $this->originals = new Filesystem(new InMemoryFilesystemAdapter());
        $this->thumbnails = new Filesystem(new InMemoryFilesystemAdapter());
        $this->listener = new PhotoThumbnailListener(new PhotoThumbnailGenerator($this->originals, $this->thumbnails));
    }

    private function persist(Photo $photo): void
    {
        $this->listener->prePersist($photo, new PrePersistEventArgs($photo, $this->createStub(EntityManagerInterface::class)));
    }

    public function testGeneratesAThumbnailAndRecordsIt(): void
    {
        $this->originals->write('a.jpg', Jpeg::plain());
        $photo = (new Photo())->setImageName('a.jpg');

        $this->persist($photo);

        self::assertTrue($this->thumbnails->fileExists('a.jpg'));
        self::assertNotNull($photo->getThumbnailGeneratedAt());
        self::assertSame('/media/photos-thumbnails/a.jpg', $photo->getThumbnailUrl());
    }

    public function testLeavesTheTimestampEmptyWhenGenerationFails(): void
    {
        $this->originals->write('a.jpg', 'not an image');
        $photo = (new Photo())->setImageName('a.jpg');

        $this->persist($photo);

        self::assertNull($photo->getThumbnailGeneratedAt());
        self::assertNull($photo->getThumbnailUrl(), 'the site falls back to the original');
    }

    public function testSkipsAPhotoThatAlreadyHasOne(): void
    {
        $this->originals->write('a.jpg', Jpeg::plain());
        $already = new \DateTimeImmutable('2020-01-01');
        $photo = (new Photo())->setImageName('a.jpg')->setThumbnailGeneratedAt($already);

        $this->persist($photo);

        self::assertSame($already, $photo->getThumbnailGeneratedAt());
        self::assertFalse($this->thumbnails->fileExists('a.jpg'));
    }

    public function testSkipsAPhotoWithoutAnImage(): void
    {
        $photo = new Photo();

        $this->persist($photo);

        self::assertNull($photo->getThumbnailGeneratedAt());
    }
}
