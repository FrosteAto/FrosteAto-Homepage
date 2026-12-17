<?php

namespace App\Tests\Functional\Api;

use App\Tests\Support\Jpeg;

final class PhotographyApiTest extends ApiTestCase
{
    public function testPhotoFields(): void
    {
        $album = $this->album('Kyoto');
        $tag = $this->tag('street');
        $photo = $this->photo('Gion at night', $album, [$tag], Jpeg::fromCamera(), featured: true);

        $item = $this->get('/api/photos/'.$photo->getId());

        self::assertSame('Gion at night', $item['title']);
        self::assertSame(['@id', '@type', 'id', 'name'], array_keys($item['album']));
        self::assertSame('Kyoto', $item['album']['name']);
        self::assertSame('Canon EOS R6', $item['camera']['name']);
        self::assertSame('canon-eos-r6', $item['camera']['slug']);
        self::assertSame([['street', 'street']], array_map(static fn ($t) => [$t['name'], $t['slug']], $item['tags']));
        self::assertTrue($item['featured']);
        self::assertSame('2024-05-17T14:03:22+00:00', $item['takenAt']);
        self::assertSame('f/2.8', $item['aperture']);
        self::assertSame('1/500s', $item['shutterSpeed']);
        self::assertSame(400, $item['iso']);
        self::assertSame('50mm', $item['focalLength']);
        self::assertSame('/media/photos/'.$photo->getImageName(), $item['imageUrl']);
        self::assertSame('/media/photos-thumbnails/'.$photo->getImageName(), $item['thumbnailUrl']);
        self::assertArrayHasKey('createdAt', $item);
    }

    public function testNeverExposesWhichPhotosStillCarryMetadata(): void
    {
        $stripped = $this->photo(bytes: Jpeg::fromCamera());
        $unstripped = $this->photo(imageName: 'old.jpg');

        foreach ([$stripped, $unstripped] as $photo) {
            $item = $this->get('/api/photos/'.$photo->getId());
            self::assertArrayNotHasKey('metadataStrippedAt', $item);
        }
    }

    public function testFiltersPhotosByAlbumSlug(): void
    {
        $kyoto = $this->album('Kyoto');
        $this->photo('In Kyoto', $kyoto);
        $this->photo('In Osaka', $this->album('Osaka'));
        $this->photo('In no album');

        self::assertSame(['In Kyoto'], $this->column('/api/photos?album.slug=kyoto', 'title'));
    }

    public function testFiltersPhotosByTagSlug(): void
    {
        $street = $this->tag('Street Life');
        $night = $this->tag('night');
        $this->photo('Both', tags: [$street, $night]);
        $this->photo('Street only', tags: [$street]);
        $this->photo('Night only', tags: [$night]);

        $titles = $this->column('/api/photos?tags.slug=street-life', 'title');
        sort($titles);

        self::assertSame(['Both', 'Street only'], $titles);
    }

    public function testAnUnknownTagMatchesNothing(): void
    {
        $this->photo('Something', tags: [$this->tag('street')]);

        self::assertSame([], $this->members('/api/photos?tags.slug=made-up'));
    }

    public function testListsPhotosNewestUploadFirst(): void
    {
        $this->setCreatedAt($this->photo('Old'), '-2 days');
        $this->setCreatedAt($this->photo('New'), '-1 hour');
        $this->setCreatedAt($this->photo('Mid'), '-1 day');

        self::assertSame(['New', 'Mid', 'Old'], $this->column('/api/photos', 'title'));
    }

    public function testAlbumFields(): void
    {
        $lens = $this->lens('RF 50mm F1.8');
        $album = $this->album('Kyoto 2024', new \DateTimeImmutable('2024-04-01'), $lens)->setDescription('Spring.');
        $cover = $this->photo('Cover', $album, bytes: Jpeg::plain());
        $album->setCoverPhoto($cover);
        $this->em()->flush();

        $item = $this->members('/api/albums?slug=kyoto-2024')[0];

        self::assertSame('Kyoto 2024', $item['name']);
        self::assertSame('kyoto-2024', $item['slug']);
        self::assertSame('Spring.', $item['description']);
        self::assertSame('2024-04-01T00:00:00+00:00', $item['takenAt']);
        self::assertSame('RF 50mm F1.8', $item['lens']['name']);
        self::assertSame($cover->getId(), $item['coverPhoto']['id']);
        self::assertSame('/media/photos/'.$cover->getImageName(), $item['coverPhoto']['imageUrl']);
        self::assertSame('/media/photos-thumbnails/'.$cover->getImageName(), $item['coverPhoto']['thumbnailUrl']);
        self::assertArrayNotHasKey('photos', $item, 'the photo list comes from /api/photos, not embedded');
    }

    public function testFindsAnAlbumBySlugOnly(): void
    {
        $this->album('Kyoto');
        $this->album('Osaka');

        self::assertSame(['Kyoto'], $this->column('/api/albums?slug=kyoto', 'name'));
        self::assertSame([], $this->members('/api/albums?slug=nara'));
    }
}
