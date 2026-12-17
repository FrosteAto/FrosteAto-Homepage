<?php

namespace App\Tests\Unit\Service;

use App\Service\PhotoMetadataStripper;
use App\Tests\Support\Jpeg;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhotoMetadataStripperTest extends TestCase
{
    private PhotoMetadataStripper $stripper;

    protected function setUp(): void
    {
        $this->stripper = new PhotoMetadataStripper();
    }

    public static function scanKinds(): iterable
    {
        yield 'baseline' => [false];
        yield 'progressive' => [true];
    }

    /**
     * A camera-like file carrying every kind of metadata the stripper must
     * remove, plus the ICC profile it must keep.
     */
    private static function loaded(bool $progressive, int $orientation = 6): string
    {
        $exif = Jpeg::exifSegment(
            [Jpeg::MAKE => 'Canon', Jpeg::ORIENTATION => $orientation, Jpeg::ARTIST => 'SERIAL-1234'],
            [Jpeg::BODY_SERIAL => 'BODY-SN-5678', Jpeg::DATE_TIME_ORIGINAL => '2024:05:17 14:03:22'],
            [Jpeg::GPS_LATITUDE_REF => 'N', Jpeg::GPS_LATITUDE => [[51, 1], [30, 1], [0, 1]]],
        );

        return Jpeg::insertAfterApp0(
            Jpeg::plain(progressive: $progressive),
            $exif,
            Jpeg::segment(0xE1, "http://ns.adobe.com/xap/1.0/\x00<x:xmpmeta>exif:GPSLatitude 51.5</x:xmpmeta>"),
            Jpeg::segment(0xED, "Photoshop 3.0\x00IPTC-CITY"),
            Jpeg::segment(0xE2, "MPF\x00MPF-PREVIEW-INDEX"),
            Jpeg::segment(0xE2, "ICC_PROFILE\x00\x01\x01ICCDATA"),
            Jpeg::segment(0xEE, "Adobe\x00\x64\x00\x00\x00\x00\x01"),
            Jpeg::segment(0xEB, 'VENDOR-BLOCK'),
        )."\xFF\xD8".Jpeg::segment(0xE1, "Exif\x00\x00PREVIEW-SERIAL")."\xFF\xD9";  // a camera's trailing embedded preview
    }

    #[DataProvider('scanKinds')]
    public function testTheFixtureReallyCarriesTheMetadata(bool $progressive): void
    {
        $original = self::loaded($progressive);

        self::assertSame(6, $this->stripper->readOrientation($original));
        self::assertStringContainsString('SERIAL-1234', $original);
        self::assertStringContainsString('BODY-SN-5678', $original);
        self::assertArrayHasKey('GPSLatitude', Jpeg::readExif($original));
    }

    #[DataProvider('scanKinds')]
    public function testDecodesToIdenticalPixels(bool $progressive): void
    {
        $original = self::loaded($progressive);

        self::assertTrue(Jpeg::samePixels($original, $this->stripper->strip($original)));
    }

    public static function leaks(): iterable
    {
        foreach (['baseline' => false, 'progressive' => true] as $kind => $progressive) {
            yield "$kind: EXIF artist/serial" => [$progressive, 'SERIAL-1234'];
            yield "$kind: EXIF body serial" => [$progressive, 'BODY-SN-5678'];
            yield "$kind: EXIF date" => [$progressive, '2024:05:17'];
            yield "$kind: camera make" => [$progressive, 'Canon'];
            yield "$kind: XMP GPS" => [$progressive, 'GPSLatitude'];
            yield "$kind: XMP namespace" => [$progressive, 'ns.adobe.com/xap'];
            yield "$kind: IPTC" => [$progressive, 'IPTC-CITY'];
            yield "$kind: MPF preview index" => [$progressive, 'MPF-PREVIEW'];
            yield "$kind: vendor APPn block" => [$progressive, 'VENDOR-BLOCK'];
            yield "$kind: trailing embedded preview" => [$progressive, 'PREVIEW-SERIAL'];
            yield "$kind: GD comment" => [$progressive, 'CREATOR'];
        }
    }

    #[DataProvider('leaks')]
    public function testRemoves(bool $progressive, string $leak): void
    {
        self::assertStringNotContainsString($leak, $this->stripper->strip(self::loaded($progressive)));
    }

    #[DataProvider('scanKinds')]
    public function testRemovesGpsFromTheParsedExif(bool $progressive): void
    {
        $exif = Jpeg::readExif($this->stripper->strip(self::loaded($progressive)));

        self::assertArrayNotHasKey('GPSLatitude', $exif);
        self::assertArrayNotHasKey('Make', $exif);
        self::assertArrayNotHasKey('DateTimeOriginal', $exif);
    }

    #[DataProvider('scanKinds')]
    public function testKeepsTheIccProfile(bool $progressive): void
    {
        self::assertStringContainsString("ICC_PROFILE\x00\x01\x01ICCDATA", $this->stripper->strip(self::loaded($progressive)));
    }

    #[DataProvider('scanKinds')]
    public function testKeepsTheAdobeSegment(bool $progressive): void
    {
        self::assertStringContainsString("\xFF\xEE", $this->stripper->strip(self::loaded($progressive)));
        self::assertStringContainsString("Adobe\x00", $this->stripper->strip(self::loaded($progressive)));
    }

    #[DataProvider('scanKinds')]
    public function testKeepsJfifFirst(bool $progressive): void
    {
        $out = $this->stripper->strip(self::loaded($progressive));

        self::assertSame("\xFF\xD8\xFF\xE0", substr($out, 0, 4));
        self::assertSame('JFIF', substr($out, 6, 4));
    }

    #[DataProvider('scanKinds')]
    public function testEndsAtTheMainImagesEndMarker(bool $progressive): void
    {
        $out = $this->stripper->strip(self::loaded($progressive));

        self::assertStringEndsWith("\xFF\xD9", $out);
        self::assertSame(1, substr_count($out, "\xFF\xD8"), 'only the main image SOI is left');
    }

    #[DataProvider('scanKinds')]
    public function testIsIdempotent(bool $progressive): void
    {
        $once = $this->stripper->strip(self::loaded($progressive));

        self::assertSame($once, $this->stripper->strip($once));
    }

    public static function orientations(): iterable
    {
        foreach (range(2, 8) as $orientation) {
            yield "orientation $orientation" => [$orientation];
        }
    }

    #[DataProvider('orientations')]
    public function testKeepsANonDefaultOrientation(int $orientation): void
    {
        $out = $this->stripper->strip(self::loaded(false, $orientation));

        self::assertSame($orientation, $this->stripper->readOrientation($out));
        self::assertSame(['Orientation'], array_values(array_intersect(array_keys(Jpeg::readExif($out)), ['Orientation', 'Make', 'Artist', 'GPSLatitude'])));
    }

    public function testDropsTheExifBlockEntirelyWhenOrientationIsDefault(): void
    {
        $out = $this->stripper->strip(self::loaded(false, 1));

        self::assertStringNotContainsString("Exif\x00\x00", $out);
    }

    public function testAddsNoOrientationTagWhenThereWasNone(): void
    {
        self::assertStringNotContainsString("Exif\x00\x00", $this->stripper->strip(Jpeg::plain()));
    }

    public function testTreatsAnOutOfRangeOrientationAsDefault(): void
    {
        $jpeg = Jpeg::withExif([Jpeg::ORIENTATION => 9, Jpeg::MAKE => 'Canon']);

        self::assertSame(1, $this->stripper->readOrientation($jpeg));
        self::assertStringNotContainsString("Exif\x00\x00", $this->stripper->strip($jpeg));
    }

    public function testOutputIsStillAValidJpegOfTheSameSize(): void
    {
        $out = $this->stripper->strip(self::loaded(false));

        self::assertSame([64, 48], Jpeg::size($out));
        self::assertSame('RBGW', Jpeg::corners($out));
    }

    public function testSkipsFillBytesBetweenSegments(): void
    {
        $jpeg = Jpeg::plain();
        $app0End = 2 + 2 + unpack('n', $jpeg, 4)[1];
        $padded = substr($jpeg, 0, $app0End)."\xFF\xFF\xFF".Jpeg::segment(0xE1, "Exif\x00\x00LEAK").substr($jpeg, $app0End);

        $out = $this->stripper->strip($padded);

        self::assertStringNotContainsString('LEAK', $out);
        self::assertTrue(Jpeg::samePixels($jpeg, $out));
    }

    public function testReturnsNonJpegInputUnchanged(): void
    {
        self::assertSame('not a jpeg', $this->stripper->strip('not a jpeg'));
        self::assertSame('', $this->stripper->strip(''));
    }

    public function testReturnsPngInputUnchanged(): void
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        self::assertSame($png, $this->stripper->strip($png));
    }

    public function testReturnsATruncatedJpegUnchanged(): void
    {
        $truncated = substr(self::loaded(false), 0, 300);

        self::assertSame($truncated, $this->stripper->strip($truncated));
    }

    public function testReturnsAJpegWithNoEndMarkerUnchanged(): void
    {
        $jpeg = Jpeg::plain();
        $noEoi = substr($jpeg, 0, -2);

        self::assertSame($noEoi, $this->stripper->strip($noEoi));
    }

    public function testReturnsAJpegWithAnImpossibleSegmentLengthUnchanged(): void
    {
        $bad = "\xFF\xD8\xFF\xE1\x00\x01junk";

        self::assertSame($bad, $this->stripper->strip($bad));
    }

    public function testReturnsAJpegWithASegmentRunningPastTheEndUnchanged(): void
    {
        $bad = "\xFF\xD8\xFF\xE1\x7F\xFFExif\x00\x00short";

        self::assertSame($bad, $this->stripper->strip($bad));
    }

    public function testReturnsAJpegWithGarbageWhereAMarkerShouldBeUnchanged(): void
    {
        $bad = "\xFF\xD8".Jpeg::segment(0xE1, 'x')."GARBAGE-NOT-A-MARKER";

        self::assertSame($bad, $this->stripper->strip($bad));
    }

    public function testReadOrientationDefaultsToOneForAnythingUnreadable(): void
    {
        self::assertSame(1, $this->stripper->readOrientation('not a jpeg'));
        self::assertSame(1, $this->stripper->readOrientation(Jpeg::plain()));
    }
}
