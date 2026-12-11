<?php

namespace App\EventListener;

use App\Entity\Camera;
use App\Entity\Photo;
use App\Repository\CameraRepository;
use App\Service\PhotoExifReader;
use App\Service\PhotoMetadataStripper;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Target;

// Priority: must strip the original before PhotoThumbnailListener copies it.
#[AsEntityListener(event: Events::prePersist, method: 'prePersist', entity: Photo::class, priority: 10)]
class PhotoExifListener
{
    public function __construct(
        private readonly PhotoExifReader $exifReader,
        private readonly CameraRepository $cameraRepository,
        private readonly PhotoMetadataStripper $metadataStripper,
        #[Target('photos.storage')] private readonly FilesystemOperator $storage,
    ) {
    }

    public function prePersist(Photo $photo, PrePersistEventArgs $args): void
    {
        if (null === $photo->getImageName()) {
            return;
        }

        $exif = $this->exifReader->readExif($photo->getImageName());
        if (null === $exif) {
            return;
        }

        if (null === $photo->getCamera()) {
            $this->applyCameraName($photo, $exif, $args);
        }

        if (null === $photo->getTakenAt()) {
            $takenAt = $this->exifReader->detectTakenAt($exif);
            if (null !== $takenAt) {
                $photo->setTakenAt($takenAt);
            }
        }

        // Unlike camera/takenAt, shooting settings have no admin form field
        // to override - a new Photo's values here are always null at this
        // point, so there's no "already set" case to skip.
        $photo->setAperture($this->exifReader->detectAperture($exif));
        $photo->setShutterSpeed($this->exifReader->detectShutterSpeed($exif));
        $photo->setIso($this->exifReader->detectIso($exif));
        $photo->setFocalLength($this->exifReader->detectFocalLength($exif));

        // Last: everything the site shows has been read from the EXIF above.
        $this->stripMetadata($photo);
    }

    private function stripMetadata(Photo $photo): void
    {
        $imageName = $photo->getImageName();
        if (null === $imageName) {
            return;
        }

        try {
            $original = $this->storage->read($imageName);
            $stripped = $this->metadataStripper->strip($original);

            if ($stripped !== $original) {
                $this->storage->write($imageName, $stripped);
            }
        } catch (\Throwable) {
            // Same defensive stance as EXIF reading itself: an unreadable
            // or unwritable file must never block the upload. The photo
            // just won't be marked as stripped, so a later backfill run
            // will pick it up.
            return;
        }

        $photo->setMetadataStrippedAt(new \DateTimeImmutable());
    }

    private function applyCameraName(Photo $photo, array $exif, PrePersistEventArgs $args): void
    {
        $name = $this->exifReader->detectCameraName($exif);
        if (null === $name) {
            return;
        }

        $camera = $this->cameraRepository->findOneBy(['name' => $name]);
        if (null === $camera) {
            $camera = new Camera();
            $camera->setName($name);
            $args->getObjectManager()->persist($camera);
        }

        $photo->setCamera($camera);
    }
}
