<?php

namespace App\Tests\Unit\Service;

use App\Service\PhotoThumbnailGenerator;
use App\Tests\Support\Jpeg;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhotoThumbnailGeneratorTest extends TestCase
{
    private Filesystem $originals;
    private Filesystem $thumbnails;
    private PhotoThumbnailGenerator $generator;

    protected function setUp(): void
    {
        $this->originals = new Filesystem(new InMemoryFilesystemAdapter());
        $this->thumbnails = new Filesystem(new InMemoryFilesystemAdapter());
        $this->generator = new PhotoThumbnailGenerator($this->originals, $this->thumbnails);
    }

    public function testFailsWhenTheOriginalIsMissing(): void
    {
        self::assertFalse($this->generator->generate('missing.jpg'));
        self::assertFalse($this->thumbnails->fileExists('missing.jpg'));
    }

    public function testFailsForAFileThatIsNotAnImage(): void
    {
        $this->originals->write('a.jpg', 'not an image');

        self::assertFalse($this->generator->generate('a.jpg'));
        self::assertFalse($this->thumbnails->fileExists('a.jpg'));
    }

    public function testCopiesANarrowUprightImageByteForByte(): void
    {
        $original = Jpeg::plain(640, 480);
        $this->originals->write('a.jpg', $original);

        self::assertTrue($this->generator->generate('a.jpg'));
        self::assertSame($original, $this->thumbnails->read('a.jpg'));
    }

    public function testCopiesAnImageExactlyAtTheMaximumWidthByteForByte(): void
    {
        $original = Jpeg::plain(800, 600);
        $this->originals->write('a.jpg', $original);

        self::assertTrue($this->generator->generate('a.jpg'));
        self::assertSame($original, $this->thumbnails->read('a.jpg'));
    }

    public function testShrinksAWideImageTo800PixelsWide(): void
    {
        $this->originals->write('a.jpg', Jpeg::plain(1600, 1200));

        self::assertTrue($this->generator->generate('a.jpg'));

        $thumbnail = $this->thumbnails->read('a.jpg');
        self::assertSame([800, 600], Jpeg::size($thumbnail));
        self::assertSame('RBGW', Jpeg::corners($thumbnail));
        self::assertSame(IMAGETYPE_JPEG, getimagesizefromstring($thumbnail)[2]);
    }

    public function testKeepsTheAspectRatioWhenShrinking(): void
    {
        $this->originals->write('a.jpg', Jpeg::plain(1000, 333));

        $this->generator->generate('a.jpg');

        self::assertSame([800, 266], Jpeg::size($this->thumbnails->read('a.jpg')));
    }

    /**
     * plain() is red/blue on top, green/white below ("RBGW"). Each EXIF
     * orientation says how those stored pixels must be turned to display
     * upright; these are the quadrants a viewer that honours the tag shows.
     */
    public static function orientations(): iterable
    {
        yield 'mirrored' => [2, 'BRWG', false];
        yield 'upside down' => [3, 'WGBR', false];
        yield 'flipped vertically' => [4, 'GWRB', false];
        yield 'transposed' => [5, 'RGBW', true];
        yield 'rotated 90 clockwise' => [6, 'GRWB', true];
        yield 'transversed' => [7, 'WBGR', true];
        yield 'rotated 90 anticlockwise' => [8, 'BWRG', true];
    }

    #[DataProvider('orientations')]
    public function testBakesTheOrientationIntoThePixels(int $orientation, string $expectedCorners, bool $swapsSides): void
    {
        $this->originals->write('a.jpg', Jpeg::withExif([Jpeg::ORIENTATION => $orientation], jpeg: Jpeg::plain(64, 48)));

        self::assertTrue($this->generator->generate('a.jpg'));

        $thumbnail = $this->thumbnails->read('a.jpg');
        self::assertSame($expectedCorners, Jpeg::corners($thumbnail));
        self::assertSame($swapsSides ? [48, 64] : [64, 48], Jpeg::size($thumbnail));
        self::assertArrayNotHasKey('Orientation', Jpeg::readExif($thumbnail), 'no tag left to rotate it a second time');
    }

    public function testRotatesBeforeShrinking(): void
    {
        $this->originals->write('a.jpg', Jpeg::withExif([Jpeg::ORIENTATION => 6], jpeg: Jpeg::plain(1600, 1200)));

        $this->generator->generate('a.jpg');

        self::assertSame([800, 1067], Jpeg::size($this->thumbnails->read('a.jpg')));
    }

    public function testTreatsAnOutOfRangeOrientationAsUpright(): void
    {
        $original = Jpeg::withExif([Jpeg::ORIENTATION => 9], jpeg: Jpeg::plain(64, 48));
        $this->originals->write('a.jpg', $original);

        self::assertTrue($this->generator->generate('a.jpg'));
        self::assertSame($original, $this->thumbnails->read('a.jpg'));
    }

    public function testHandlesNonJpegImages(): void
    {
        $image = imagecreatetruecolor(1200, 900);
        ob_start();
        imagepng($image);
        $this->originals->write('a.png', (string) ob_get_clean());

        self::assertTrue($this->generator->generate('a.png'));
        self::assertSame([800, 600], Jpeg::size($this->thumbnails->read('a.png')));
    }

    public function testNeverThrowsWhenTheThumbnailCannotBeWritten(): void
    {
        $this->originals->write('a.jpg', Jpeg::plain());
        $thumbnails = $this->createStub(FilesystemOperator::class);
        $thumbnails->method('write')->willThrowException(new \RuntimeException('disk full'));

        self::assertFalse((new PhotoThumbnailGenerator($this->originals, $thumbnails))->generate('a.jpg'));
    }

    public function testNeverThrowsWhenAResizedThumbnailCannotBeWritten(): void
    {
        $this->originals->write('a.jpg', Jpeg::plain(1600, 1200));
        $thumbnails = $this->createStub(FilesystemOperator::class);
        $thumbnails->method('write')->willThrowException(new \RuntimeException('disk full'));

        self::assertFalse((new PhotoThumbnailGenerator($this->originals, $thumbnails))->generate('a.jpg'));
    }

    public function testNeverTouchesTheOriginal(): void
    {
        $original = Jpeg::withExif([Jpeg::ORIENTATION => 6], jpeg: Jpeg::plain(1600, 1200));
        $this->originals->write('a.jpg', $original);

        $this->generator->generate('a.jpg');

        self::assertSame($original, $this->originals->read('a.jpg'));
    }
}
