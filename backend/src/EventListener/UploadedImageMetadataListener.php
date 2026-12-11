<?php

namespace App\EventListener;

use App\Entity\MusicAlbum;
use App\Entity\Recipe;
use App\Service\PhotoMetadataStripper;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Target;

/**
 * Recipe photos and album covers are served as uploaded, so strip the same
 * identifying metadata Photo originals lose (see PhotoExifListener).
 */
#[AsEntityListener(event: Events::prePersist, method: 'recipe', entity: Recipe::class)]
#[AsEntityListener(event: Events::preUpdate, method: 'recipe', entity: Recipe::class)]
#[AsEntityListener(event: Events::prePersist, method: 'musicAlbum', entity: MusicAlbum::class)]
#[AsEntityListener(event: Events::preUpdate, method: 'musicAlbum', entity: MusicAlbum::class)]
class UploadedImageMetadataListener
{
    public function __construct(
        private readonly PhotoMetadataStripper $stripper,
        #[Target('recipes.storage')] private readonly FilesystemOperator $recipes,
        #[Target('music_covers.storage')] private readonly FilesystemOperator $covers,
    ) {
    }

    public function recipe(Recipe $recipe): void
    {
        $this->strip($this->recipes, $recipe->getImageName());
    }

    public function musicAlbum(MusicAlbum $album): void
    {
        $this->strip($this->covers, $album->getCoverImageName());
    }

    private function strip(FilesystemOperator $storage, ?string $name): void
    {
        if (null === $name) {
            return;
        }

        try {
            $original = $storage->read($name);
            $stripped = $this->stripper->strip($original);
            if ($stripped !== $original) {
                $storage->write($name, $stripped);
            }
        } catch (\Throwable) {
            // A missing or unwritable file must never block saving the entity.
        }
    }
}
