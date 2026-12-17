<?php

namespace App\Tests\Support;

/**
 * Builds real JPEG files in memory for tests: drawn with GD, with any EXIF
 * (camera, date, settings, GPS, orientation) planted as a genuine APP1
 * segment that exif_read_data() parses like a camera's own.
 *
 * EXIF tag values:
 *   string           -> ASCII
 *   int              -> SHORT
 *   [num, den]       -> one RATIONAL
 *   [[n, d], ...]    -> several RATIONALs (e.g. GPS coordinates)
 */
final class Jpeg
{
    public const MAKE = 0x010F;
    public const MODEL = 0x0110;
    public const ORIENTATION = 0x0112;
    public const ARTIST = 0x013B;
    public const DATE_TIME = 0x0132;
    public const BODY_SERIAL = 0xA431;
    public const EXPOSURE_TIME = 0x829A;
    public const F_NUMBER = 0x829D;
    public const ISO = 0x8827;
    public const DATE_TIME_ORIGINAL = 0x9003;
    public const DATE_TIME_DIGITIZED = 0x9004;
    public const FOCAL_LENGTH = 0x920A;
    public const GPS_LATITUDE_REF = 0x0001;
    public const GPS_LATITUDE = 0x0002;

    private const EXIF_IFD_POINTER = 0x8769;
    private const GPS_IFD_POINTER = 0x8825;

    /**
     * A plain GD-encoded JPEG: SOI, APP0 (JFIF), a COM "CREATOR: gd-jpeg"
     * segment, the image itself, EOI. Its quadrants are four different
     * colours (see corners()), so every flip and rotation is detectable.
     */
    public static function plain(int $width = 64, int $height = 48, bool $progressive = false): string
    {
        $image = imagecreatetruecolor($width, $height);
        $midX = intdiv($width, 2);
        $midY = intdiv($height, 2);
        imagefilledrectangle($image, 0, 0, $midX - 1, $midY - 1, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, $midX, 0, $width - 1, $midY - 1, imagecolorallocate($image, 0, 0, 255));
        imagefilledrectangle($image, 0, $midY, $midX - 1, $height - 1, imagecolorallocate($image, 0, 255, 0));
        imagefilledrectangle($image, $midX, $midY, $width - 1, $height - 1, imagecolorallocate($image, 255, 255, 255));
        imageinterlace($image, $progressive);

        ob_start();
        imagejpeg($image, null, 95);

        return (string) ob_get_clean();
    }

    /**
     * The colour of each quadrant as decoded, top-left, top-right,
     * bottom-left, bottom-right: R(ed), B(lue), G(reen) or W(hite).
     * plain() gives "RBGW".
     */
    public static function corners(string $jpeg): string
    {
        $image = imagecreatefromstring($jpeg);
        $w = imagesx($image);
        $h = imagesy($image);
        $out = '';
        foreach ([[1, 1], [3, 1], [1, 3], [3, 3]] as [$qx, $qy]) {
            $rgb = imagecolorat($image, intdiv($w * $qx, 4), intdiv($h * $qy, 4));
            $out .= self::colourName(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
        }

        return $out;
    }

    private static function colourName(int $r, int $g, int $b): string
    {
        return match (true) {
            $r > 200 && $g > 200 && $b > 200 => 'W',
            $r > 200 => 'R',
            $g > 200 => 'G',
            $b > 200 => 'B',
            default => '?',
        };
    }

    /**
     * $exif keys are tag ids from the constants above; each lands in the
     * IFD it belongs in (IFD0, the EXIF sub-IFD or the GPS sub-IFD).
     *
     * @param array<int, string|int|array<mixed>> $ifd0
     * @param array<int, string|int|array<mixed>> $exifIfd
     * @param array<int, string|int|array<mixed>> $gpsIfd
     */
    public static function withExif(array $ifd0 = [], array $exifIfd = [], array $gpsIfd = [], ?string $jpeg = null): string
    {
        return self::insertAfterApp0($jpeg ?? self::plain(), self::exifSegment($ifd0, $exifIfd, $gpsIfd));
    }

    /**
     * Typical camera EXIF: make/model, the shutter time, settings.
     */
    public static function fromCamera(
        string $make = 'Canon',
        string $model = 'Canon EOS R6',
        string $takenAt = '2024:05:17 14:03:22',
        array $fNumber = [28, 10],
        array $exposure = [1, 500],
        int $iso = 400,
        array $focalLength = [50, 1],
        int $orientation = 1,
        ?string $jpeg = null,
    ): string {
        return self::withExif(
            [self::MAKE => $make, self::MODEL => $model, self::ORIENTATION => $orientation],
            [
                self::EXPOSURE_TIME => $exposure,
                self::F_NUMBER => $fNumber,
                self::ISO => $iso,
                self::DATE_TIME_ORIGINAL => $takenAt,
                self::FOCAL_LENGTH => $focalLength,
            ],
            jpeg: $jpeg,
        );
    }

    public static function segment(int $marker, string $payload): string
    {
        return "\xFF".\chr($marker).pack('n', 2 + \strlen($payload)).$payload;
    }

    public static function insertAfterApp0(string $jpeg, string ...$segments): string
    {
        $app0End = 2 + 2 + unpack('n', $jpeg, 4)[1];

        return substr($jpeg, 0, $app0End).implode('', $segments).substr($jpeg, $app0End);
    }

    /**
     * @param array<int, string|int|array<mixed>> $ifd0
     * @param array<int, string|int|array<mixed>> $exifIfd
     * @param array<int, string|int|array<mixed>> $gpsIfd
     */
    public static function exifSegment(array $ifd0 = [], array $exifIfd = [], array $gpsIfd = []): string
    {
        // Pointers are LONGs whose values depend on layout: size everything
        // with placeholder offsets first, then build for real.
        $withPointers = static function (int $exifOffset, int $gpsOffset) use ($ifd0, $exifIfd, $gpsIfd): array {
            $entries = $ifd0;
            if ([] !== $exifIfd) {
                $entries[self::EXIF_IFD_POINTER] = ['long', $exifOffset];
            }
            if ([] !== $gpsIfd) {
                $entries[self::GPS_IFD_POINTER] = ['long', $gpsOffset];
            }

            return $entries;
        };

        $ifd0Length = \strlen(self::ifd($withPointers(0, 0), 8));
        $exifOffset = 8 + $ifd0Length;
        $exifBytes = [] !== $exifIfd ? self::ifd($exifIfd, $exifOffset) : '';
        $gpsOffset = $exifOffset + \strlen($exifBytes);
        $gpsBytes = [] !== $gpsIfd ? self::ifd($gpsIfd, $gpsOffset) : '';

        $tiff = "MM\x00\x2A".pack('N', 8).self::ifd($withPointers($exifOffset, $gpsOffset), 8).$exifBytes.$gpsBytes;

        return self::segment(0xE1, "Exif\x00\x00".$tiff);
    }

    /**
     * One IFD (entries, next-IFD offset 0, then its out-of-line values),
     * as it sits at $offset from the start of the TIFF header.
     *
     * @param array<int, mixed> $entries
     */
    private static function ifd(array $entries, int $offset): string
    {
        ksort($entries);
        $dataOffset = $offset + 2 + 12 * \count($entries) + 4;
        $head = pack('n', \count($entries));
        $data = '';

        foreach ($entries as $tag => $value) {
            [$type, $count, $bytes] = self::encode($value);
            if (\strlen($bytes) <= 4) {
                $head .= pack('nnN', $tag, $type, $count).str_pad($bytes, 4, "\x00");
                continue;
            }
            $head .= pack('nnNN', $tag, $type, $count, $dataOffset + \strlen($data));
            $data .= $bytes;
            if (1 === \strlen($data) % 2) {
                $data .= "\x00";
            }
        }

        return $head.pack('N', 0).$data;
    }

    /**
     * @return array{int, int, string} TIFF type, count, value bytes
     */
    private static function encode(mixed $value): array
    {
        if (\is_string($value)) {
            return [2, \strlen($value) + 1, $value."\x00"];
        }
        if (\is_int($value)) {
            return [3, 1, pack('n', $value)];
        }
        if (\is_array($value) && 'long' === ($value[0] ?? null)) {
            return [4, 1, pack('N', $value[1])];
        }
        if (\is_array($value) && \is_int($value[0] ?? null)) {
            return [5, 1, pack('NN', $value[0], $value[1])];
        }
        if (\is_array($value)) {
            return [5, \count($value), implode('', array_map(static fn (array $r): string => pack('NN', $r[0], $r[1]), $value))];
        }

        throw new \InvalidArgumentException('Unsupported EXIF value: '.get_debug_type($value));
    }

    /**
     * @return array{int, int}
     */
    public static function size(string $jpeg): array
    {
        $info = getimagesizefromstring($jpeg);

        return [$info[0], $info[1]];
    }

    public static function samePixels(string $a, string $b): bool
    {
        $ia = imagecreatefromstring($a);
        $ib = imagecreatefromstring($b);
        if (!$ia || !$ib || imagesx($ia) !== imagesx($ib) || imagesy($ia) !== imagesy($ib)) {
            return false;
        }
        for ($x = 0; $x < imagesx($ia); ++$x) {
            for ($y = 0; $y < imagesy($ia); ++$y) {
                if (imagecolorat($ia, $x, $y) !== imagecolorat($ib, $x, $y)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Reads EXIF back from bytes, the way the app's services do.
     *
     * @return array<string, mixed>
     */
    public static function readExif(string $jpeg): array
    {
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($jpeg));

        return false === $exif ? [] : $exif;
    }
}
