<?php

namespace App\Tests\Unit\EventListener;

use App\Entity\MusicAlbum;
use App\Entity\Recipe;
use App\EventListener\UploadedImageMetadataListener;
use App\Service\PhotoMetadataStripper;
use App\Tests\Support\Jpeg;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;

final class UploadedImageMetadataListenerTest extends TestCase
{
    private Filesystem $recipes;
    private Filesystem $covers;

    protected function setUp(): void
    {
        $this->recipes = new Filesystem(new InMemoryFilesystemAdapter());
        $this->covers = new Filesystem(new InMemoryFilesystemAdapter());
    }

    private function listener(?FilesystemOperator $recipes = null, ?FilesystemOperator $covers = null): UploadedImageMetadataListener
    {
        return new UploadedImageMetadataListener(new PhotoMetadataStripper(), $recipes ?? $this->recipes, $covers ?? $this->covers);
    }

    private static function withGps(): string
    {
        return Jpeg::withExif(
            [Jpeg::ARTIST => 'OWNER-NAME'],
            [],
            [Jpeg::GPS_LATITUDE_REF => 'N', Jpeg::GPS_LATITUDE => [[51, 1], [30, 1], [0, 1]]],
        );
    }

    public function testStripsARecipePhoto(): void
    {
        $this->recipes->write('r.jpg', self::withGps());

        $this->listener()->recipe((new Recipe())->setImageName('r.jpg'));

        self::assertStringNotContainsString('OWNER-NAME', $this->recipes->read('r.jpg'));
        self::assertArrayNotHasKey('GPSLatitude', Jpeg::readExif($this->recipes->read('r.jpg')));
    }

    public function testStripsAMusicAlbumCover(): void
    {
        $this->covers->write('c.jpg', self::withGps());

        $this->listener()->musicAlbum((new MusicAlbum())->setCoverImageName('c.jpg'));

        self::assertStringNotContainsString('OWNER-NAME', $this->covers->read('c.jpg'));
    }

    public function testEachEntityUsesItsOwnStorage(): void
    {
        $this->recipes->write('same.jpg', self::withGps());
        $this->covers->write('same.jpg', self::withGps());

        $this->listener()->musicAlbum((new MusicAlbum())->setCoverImageName('same.jpg'));

        self::assertStringContainsString('OWNER-NAME', $this->recipes->read('same.jpg'));
        self::assertStringNotContainsString('OWNER-NAME', $this->covers->read('same.jpg'));
    }

    public function testDoesNothingWithoutAnImage(): void
    {
        $recipes = $this->createMock(FilesystemOperator::class);
        $recipes->expects(self::never())->method('read');
        $covers = $this->createMock(FilesystemOperator::class);
        $covers->expects(self::never())->method('read');

        $this->listener($recipes, $covers)->recipe(new Recipe());
        $this->listener($recipes, $covers)->musicAlbum(new MusicAlbum());
    }

    public function testDoesNotRewriteAFileThatIsAlreadyClean(): void
    {
        $recipes = $this->createMock(FilesystemOperator::class);
        $recipes->method('read')->willReturn((new PhotoMetadataStripper())->strip(self::withGps()));
        $recipes->expects(self::never())->method('write');

        $this->listener($recipes)->recipe((new Recipe())->setImageName('r.jpg'));
    }

    public function testNeverBlocksSavingWhenTheFileIsMissing(): void
    {
        $this->expectNotToPerformAssertions();

        $this->listener()->recipe((new Recipe())->setImageName('missing.jpg'));
        $this->listener()->musicAlbum((new MusicAlbum())->setCoverImageName('missing.jpg'));
    }

    public function testNeverBlocksSavingWhenTheFileCannotBeWritten(): void
    {
        $this->expectNotToPerformAssertions();
        $recipes = $this->createStub(FilesystemOperator::class);
        $recipes->method('read')->willReturn(self::withGps());
        $recipes->method('write')->willThrowException(new \RuntimeException('read-only'));

        $this->listener($recipes)->recipe((new Recipe())->setImageName('r.jpg'));
    }
}
