<?php

namespace App\Tests\Unit\Service;

use App\Service\PhotoExifReader;
use App\Tests\Support\Jpeg;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhotoExifReaderTest extends TestCase
{
    private Filesystem $storage;
    private PhotoExifReader $reader;

    protected function setUp(): void
    {
        $this->storage = new Filesystem(new InMemoryFilesystemAdapter());
        $this->reader = new PhotoExifReader($this->storage);
    }

    public function testReadsExifFromStorage(): void
    {
        $this->storage->write('a.jpg', Jpeg::fromCamera());

        $exif = $this->reader->readExif('a.jpg');

        self::assertIsArray($exif);
        self::assertSame('Canon', $exif['Make']);
        self::assertSame('28/10', $exif['FNumber']);
    }

    public function testReturnsNullForAMissingFile(): void
    {
        self::assertNull($this->reader->readExif('missing.jpg'));
    }

    public function testReturnsNullForAFileThatIsNotAnImage(): void
    {
        $this->storage->write('a.jpg', 'definitely not a jpeg');

        self::assertNull($this->reader->readExif('a.jpg'));
    }

    public function testReturnsNullWhenStorageThrows(): void
    {
        $storage = $this->createStub(FilesystemOperator::class);
        $storage->method('readStream')->willThrowException(new \RuntimeException('disk gone'));

        self::assertNull((new PhotoExifReader($storage))->readExif('a.jpg'));
    }

    public function testClosesTheStreamAfterReading(): void
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, Jpeg::fromCamera());
        rewind($stream);
        $storage = $this->createStub(FilesystemOperator::class);
        $storage->method('readStream')->willReturn($stream);

        (new PhotoExifReader($storage))->readExif('a.jpg');

        self::assertFalse(\is_resource($stream));
    }

    public static function cameraNames(): iterable
    {
        yield 'model repeats the make' => ['Canon', 'Canon EOS R6', 'Canon EOS R6'];
        yield 'verbose make, model repeats its first word' => ['NIKON CORPORATION', 'NIKON D750', 'NIKON D750'];
        yield 'brand match ignores case' => ['SONY', 'Sony ILCE-7M3', 'Sony ILCE-7M3'];
        yield 'model without the brand gets it prefixed' => ['FUJIFILM', 'X-T4', 'FUJIFILM X-T4'];
        yield 'verbose make kept whole when the model lacks the brand' => ['OLYMPUS IMAGING CORP.', 'E-M10', 'OLYMPUS IMAGING CORP. E-M10'];
        yield 'surrounding whitespace trimmed' => ['  Canon  ', '  Canon EOS R6 ', 'Canon EOS R6'];
        yield 'make only' => ['Leica', '', 'Leica'];
        yield 'model only' => ['', 'iPhone 15', 'iPhone 15'];
        yield 'whitespace-only parts count as missing' => ['   ', ' iPhone 15 ', 'iPhone 15'];
    }

    #[DataProvider('cameraNames')]
    public function testDetectsCameraName(string $make, string $model, string $expected): void
    {
        self::assertSame($expected, $this->reader->detectCameraName(['Make' => $make, 'Model' => $model]));
    }

    public function testCameraNameIsNullWithoutMakeOrModel(): void
    {
        self::assertNull($this->reader->detectCameraName([]));
        self::assertNull($this->reader->detectCameraName(['Make' => '', 'Model' => '']));
        self::assertNull($this->reader->detectCameraName(['Make' => ' ', 'Model' => "\t"]));
    }

    public function testCameraNameIsClampedToTheColumnLength(): void
    {
        $name = $this->reader->detectCameraName(['Make' => '', 'Model' => str_repeat('é', 150)]);

        self::assertSame(100, mb_strlen($name));
        self::assertTrue(mb_check_encoding($name, 'UTF-8'), 'clamping must not split a multibyte character');
    }

    public function testTakenAtComesFromDateTimeOriginal(): void
    {
        $date = $this->reader->detectTakenAt(['DateTimeOriginal' => '2024:05:17 14:03:22']);

        self::assertSame('2024-05-17 14:03:22', $date?->format('Y-m-d H:i:s'));
    }

    public function testTakenAtFallsBackToDateTimeDigitized(): void
    {
        $date = $this->reader->detectTakenAt(['DateTimeDigitized' => '2023:01:02 03:04:05']);

        self::assertSame('2023-01-02 03:04:05', $date?->format('Y-m-d H:i:s'));
    }

    public function testTakenAtPrefersOriginalOverDigitized(): void
    {
        $date = $this->reader->detectTakenAt([
            'DateTimeOriginal' => '2024:05:17 14:03:22',
            'DateTimeDigitized' => '2020:01:01 00:00:00',
        ]);

        self::assertSame('2024-05-17', $date?->format('Y-m-d'));
    }

    public function testTakenAtNeverUsesTheFileModificationDateTime(): void
    {
        self::assertNull($this->reader->detectTakenAt(['DateTime' => '2024:05:17 14:03:22']));
    }

    public function testTakenAtTrimsWhitespace(): void
    {
        self::assertNotNull($this->reader->detectTakenAt(['DateTimeOriginal' => ' 2024:05:17 14:03:22 ']));
    }

    public static function unusableDates(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
        yield 'not a date' => ['yesterday-ish'];
        yield 'ISO format' => ['2024-05-17T14:03:22'];
        yield 'not a string' => [20240517];
        yield 'array' => [['2024:05:17 14:03:22']];
    }

    #[DataProvider('unusableDates')]
    public function testTakenAtIsNullForUnusableValues(mixed $value): void
    {
        self::assertNull($this->reader->detectTakenAt(['DateTimeOriginal' => $value]));
    }

    public static function apertures(): iterable
    {
        yield 'rational' => ['28/10', 'f/2.8'];
        yield 'whole number rational' => ['8/1', 'f/8'];
        yield 'two-digit whole' => ['22/1', 'f/22'];
        yield 'ten (no stray zero trimmed)' => ['10/1', 'f/10'];
        yield 'rounded to one decimal' => ['5657/1000', 'f/5.7'];
        yield 'already numeric' => [1.4, 'f/1.4'];
        yield 'numeric string' => ['4', 'f/4'];
    }

    #[DataProvider('apertures')]
    public function testDetectsAperture(mixed $raw, string $expected): void
    {
        self::assertSame($expected, $this->reader->detectAperture(['FNumber' => $raw]));
    }

    public static function unusableRationals(): iterable
    {
        yield 'missing' => [null];
        yield 'zero' => ['0/1'];
        yield 'division by zero' => ['1/0'];
        yield 'negative' => ['-28/10'];
        yield 'text' => ['abc'];
        yield 'array' => [['28/10']];
    }

    #[DataProvider('unusableRationals')]
    public function testApertureIsNullForUnusableValues(mixed $raw): void
    {
        self::assertNull($this->reader->detectAperture(null === $raw ? [] : ['FNumber' => $raw]));
    }

    public static function shutterSpeeds(): iterable
    {
        yield 'fraction' => ['1/500', '1/500s'];
        yield 'unreduced fraction' => ['10/2500', '1/250s'];
        yield 'third of a second' => ['1/3', '1/3s'];
        yield 'one second' => ['1/1', '1s'];
        yield 'long exposure' => ['30/1', '30s'];
        yield 'fractional seconds' => ['13/10', '1.3s'];
        yield 'already numeric' => [0.004, '1/250s'];
    }

    #[DataProvider('shutterSpeeds')]
    public function testDetectsShutterSpeed(mixed $raw, string $expected): void
    {
        self::assertSame($expected, $this->reader->detectShutterSpeed(['ExposureTime' => $raw]));
    }

    #[DataProvider('unusableRationals')]
    public function testShutterSpeedIsNullForUnusableValues(mixed $raw): void
    {
        self::assertNull($this->reader->detectShutterSpeed(null === $raw ? [] : ['ExposureTime' => $raw]));
    }

    public static function isoValues(): iterable
    {
        yield 'int' => [400, 400];
        yield 'numeric string' => ['800', 800];
        yield 'bracketed shots report an array, first applies' => [[100, 200, 400], 100];
    }

    #[DataProvider('isoValues')]
    public function testDetectsIso(mixed $raw, int $expected): void
    {
        self::assertSame($expected, $this->reader->detectIso(['ISOSpeedRatings' => $raw]));
    }

    public function testIsoIsNullForUnusableValues(): void
    {
        self::assertNull($this->reader->detectIso([]));
        self::assertNull($this->reader->detectIso(['ISOSpeedRatings' => []]));
        self::assertNull($this->reader->detectIso(['ISOSpeedRatings' => 'auto']));
    }

    public static function focalLengths(): iterable
    {
        yield 'whole' => ['50/1', '50mm'];
        yield 'rounded half up' => ['185/10', '19mm'];
        yield 'rounded down' => ['242/10', '24mm'];
        yield 'numeric' => [35, '35mm'];
    }

    #[DataProvider('focalLengths')]
    public function testDetectsFocalLength(mixed $raw, string $expected): void
    {
        self::assertSame($expected, $this->reader->detectFocalLength(['FocalLength' => $raw]));
    }

    #[DataProvider('unusableRationals')]
    public function testFocalLengthIsNullForUnusableValues(mixed $raw): void
    {
        self::assertNull($this->reader->detectFocalLength(null === $raw ? [] : ['FocalLength' => $raw]));
    }

    public function testEndToEndFromARealFile(): void
    {
        $this->storage->write('a.jpg', Jpeg::fromCamera(
            make: 'NIKON CORPORATION',
            model: 'NIKON Z 6',
            takenAt: '2022:08:01 09:30:00',
            fNumber: [40, 10],
            exposure: [1, 1000],
            iso: 1600,
            focalLength: [85, 1],
        ));

        $exif = $this->reader->readExif('a.jpg');

        self::assertSame('NIKON Z 6', $this->reader->detectCameraName($exif));
        self::assertSame('2022-08-01 09:30:00', $this->reader->detectTakenAt($exif)?->format('Y-m-d H:i:s'));
        self::assertSame('f/4', $this->reader->detectAperture($exif));
        self::assertSame('1/1000s', $this->reader->detectShutterSpeed($exif));
        self::assertSame(1600, $this->reader->detectIso($exif));
        self::assertSame('85mm', $this->reader->detectFocalLength($exif));
    }
}
