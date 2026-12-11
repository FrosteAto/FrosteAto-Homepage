<?php

// Self-check for PhotoMetadataStripper, run in CI: php tests/check-photo-metadata-stripper.php
// Builds JPEGs with GD, plants every kind of metadata the stripper must
// remove (and the bits it must keep), then checks the result.

use App\Service\PhotoMetadataStripper;

require dirname(__DIR__).'/vendor/autoload.php';

function check(bool $ok, string $what): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $what\n");
        exit(1);
    }
    echo "ok   $what\n";
}

function jpeg(bool $progressive): string
{
    $im = imagecreatetruecolor(64, 48);
    for ($x = 0; $x < 64; ++$x) {
        for ($y = 0; $y < 48; ++$y) {
            imagesetpixel($im, $x, $y, imagecolorallocate($im, $x * 4, $y * 5, ($x + $y) * 2));
        }
    }
    imageinterlace($im, $progressive);
    ob_start();
    imagejpeg($im, null, 90);  // GD adds a COM "CREATOR: gd-jpeg" segment

    return ob_get_clean();
}

function segment(int $marker, string $payload): string
{
    return "\xFF".chr($marker).pack('n', 2 + strlen($payload)).$payload;
}

// EXIF with Orientation 6 and an Artist string standing in for serials/owner.
function exifSegment(): string
{
    $artist = "SERIAL-1234\x00";
    $tiff = "MM\x00\x2A".pack('N', 8).pack('n', 2)
        .pack('nnN', 0x0112, 3, 1).pack('nn', 6, 0)
        .pack('nnNN', 0x013B, 2, strlen($artist), 38)
        .pack('N', 0).$artist;

    return segment(0xE1, "Exif\x00\x00".$tiff);
}

function plant(string $clean): string
{
    // After SOI and GD's APP0, before everything else.
    $app0End = 2 + 2 + unpack('n', $clean, 4)[1];

    return substr($clean, 0, $app0End)
        .exifSegment()
        .segment(0xE1, "http://ns.adobe.com/xap/1.0/\x00<x:xmpmeta>exif:GPSLatitude 51.5</x:xmpmeta>")
        .segment(0xED, "Photoshop 3.0\x00IPTC-CITY")
        .segment(0xE2, "MPF\x00MPF-PREVIEW-INDEX")
        .segment(0xE2, "ICC_PROFILE\x00\x01\x01ICCDATA")
        .substr($clean, $app0End)
        ."\xFF\xD8".segment(0xE1, "Exif\x00\x00PREVIEW-SERIAL")."\xFF\xD9";  // trailing embedded preview
}

function samePixels(string $a, string $b): bool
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

$stripper = new PhotoMetadataStripper();

foreach (['baseline' => false, 'progressive' => true] as $kind => $progressive) {
    $original = plant(jpeg($progressive));
    $out = $stripper->strip($original);

    check(6 === $stripper->readOrientation($original), "$kind: test file really carries orientation 6");
    check(samePixels($original, $out), "$kind: decodes to identical pixels");
    foreach (['SERIAL-1234', 'GPSLatitude', 'IPTC-CITY', 'MPF-PREVIEW', 'PREVIEW-SERIAL', 'CREATOR'] as $leak) {
        check(!str_contains($out, $leak), "$kind: $leak removed");
    }
    check(str_contains($out, "ICC_PROFILE\x00\x01\x01ICCDATA"), "$kind: ICC profile kept");
    check(6 === $stripper->readOrientation($out), "$kind: orientation 6 kept");
    check(str_ends_with($out, "\xFF\xD9"), "$kind: ends at the main image's EOI");
    check($out === $stripper->strip($out), "$kind: stripping twice changes nothing");
}

$plain = jpeg(false);
check(!str_contains($stripper->strip($plain), "Exif\x00\x00"), 'no orientation tag added when there was none');
check('not a jpeg' === $stripper->strip('not a jpeg'), 'non-JPEG input returned unchanged');
$truncated = substr(plant($plain), 0, 300);
check($truncated === $stripper->strip($truncated), 'truncated JPEG returned unchanged');

echo "all checks passed\n";
