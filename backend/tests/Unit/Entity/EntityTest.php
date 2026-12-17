<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Album;
use App\Entity\Camera;
use App\Entity\Lens;
use App\Entity\MusicAlbum;
use App\Entity\Photo;
use App\Entity\Post;
use App\Entity\Publishable;
use App\Entity\Recipe;
use App\Entity\RecipeCategory;
use App\Entity\Tag;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Attribute\Groups;

final class EntityTest extends TestCase
{
    public function testPhotoDefaults(): void
    {
        $before = new \DateTimeImmutable();
        $photo = new Photo();

        self::assertFalse($photo->isFeatured());
        self::assertCount(0, $photo->getTags());
        self::assertNull($photo->getThumbnailGeneratedAt());
        self::assertNull($photo->getMetadataStrippedAt());
        self::assertGreaterThanOrEqual($before, $photo->getCreatedAt());
    }

    public function testPhotoImageUrl(): void
    {
        $photo = new Photo();
        self::assertNull($photo->getImageUrl());

        $photo->setImageName('abc.jpg');
        self::assertSame('/media/photos/abc.jpg', $photo->getImageUrl());
    }

    public function testPhotoThumbnailUrlOnlyOnceOneHasBeenGenerated(): void
    {
        $photo = (new Photo())->setImageName('abc.jpg');
        self::assertNull($photo->getThumbnailUrl());

        $photo->setThumbnailGeneratedAt(new \DateTimeImmutable());
        self::assertSame('/media/photos-thumbnails/abc.jpg', $photo->getThumbnailUrl());
    }

    public function testPhotoThumbnailUrlNeedsAnImage(): void
    {
        $photo = (new Photo())->setThumbnailGeneratedAt(new \DateTimeImmutable());

        self::assertNull($photo->getThumbnailUrl());
    }

    public function testPhotoToStringFallsBackFromTitleToFileToPlaceholder(): void
    {
        $photo = new Photo();
        self::assertSame('Photo #?', (string) $photo);

        $photo->setImageName('abc.jpg');
        self::assertSame('abc.jpg', (string) $photo);

        $photo->setTitle('Sunset');
        self::assertSame('Sunset', (string) $photo);
    }

    public function testPhotoTagsAreNotDuplicated(): void
    {
        $tag = (new Tag())->setName('street');
        $photo = (new Photo())->addTag($tag)->addTag($tag);

        self::assertCount(1, $photo->getTags());

        $photo->removeTag($tag);
        self::assertCount(0, $photo->getTags());
    }

    public function testPhotoStrippedTimestampIsNeverSerialised(): void
    {
        // A null here on the public API would list exactly the photos still
        // leaking metadata.
        $property = new \ReflectionProperty(Photo::class, 'metadataStrippedAt');

        self::assertSame([], $property->getAttributes(Groups::class));
    }

    public function testRecipeImageUrl(): void
    {
        $recipe = new Recipe();
        self::assertNull($recipe->getImageUrl());

        $recipe->setImageName('r.jpg');
        self::assertSame('/media/recipes/r.jpg', $recipe->getImageUrl());
    }

    public function testMusicAlbumCoverUrl(): void
    {
        $album = new MusicAlbum();
        self::assertNull($album->getCoverImageUrl());

        $album->setCoverImageName('c.jpg');
        self::assertSame('/media/music-covers/c.jpg', $album->getCoverImageUrl());
    }

    public function testOnlyPostsAndRecipesHaveADraftFlow(): void
    {
        self::assertInstanceOf(Publishable::class, new Post());
        self::assertInstanceOf(Publishable::class, new Recipe());

        foreach ([Album::class, Photo::class, Tag::class, Camera::class, Lens::class, MusicAlbum::class, RecipeCategory::class] as $class) {
            self::assertNotInstanceOf(Publishable::class, new $class(), $class);
        }
    }

    public function testDraftsStartUnpublished(): void
    {
        self::assertNull((new Post())->getPublishedAt());
        self::assertNull((new Recipe())->getPublishedAt());
    }

    public function testToStringUsesTheHumanName(): void
    {
        self::assertSame('Kyoto', (string) (new Album())->setName('Kyoto'));
        self::assertSame('street', (string) (new Tag())->setName('street'));
        self::assertSame('Canon EOS R6', (string) (new Camera())->setName('Canon EOS R6'));
        self::assertSame('RF 50mm', (string) (new Lens())->setName('RF 50mm'));
        self::assertSame('Dinner', (string) (new RecipeCategory())->setName('Dinner'));
        self::assertSame('Ramen', (string) (new Recipe())->setTitle('Ramen'));
        self::assertSame('Debut', (string) (new MusicAlbum())->setTitle('Debut'));
    }

    public function testCollectionsStartEmpty(): void
    {
        self::assertCount(0, (new Album())->getPhotos());
        self::assertCount(0, (new Tag())->getPhotos());
        self::assertCount(0, (new Camera())->getPhotos());
        self::assertCount(0, (new Lens())->getAlbums());
        self::assertCount(0, (new RecipeCategory())->getRecipes());
    }
}
