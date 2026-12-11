<?php

namespace App\Service;

/**
 * Removes every metadata block from a JPEG that can identify the person or
 * place behind it: all EXIF (GPS, body/lens serial numbers, owner, maker
 * notes), XMP, IPTC, comments, and embedded preview images appended after
 * the main image. The image data itself is copied byte for byte: no
 * recompression, no quality loss.
 *
 * Keeps only what changes how the photo displays: the EXIF orientation
 * (rebuilt as a one-tag EXIF block, or portrait shots would show sideways),
 * the ICC colour profile, and the JFIF/Adobe markers.
 *
 * Always safe to call: returns the input unchanged if it isn't a JPEG or
 * can't be parsed.
 *
 * shortcut: only JPEG is cleaned; PNG/WebP/GIF uploads keep any metadata
 * they carry. Every live photo is JPEG - add chunk stripping if other
 * formats start being uploaded.
 */
class PhotoMetadataStripper
{
    public function strip(string $jpeg): string
    {
        if (!str_starts_with($jpeg, "\xFF\xD8")) {
            return $jpeg;
        }

        $length = \strlen($jpeg);
        $leading = '';  // APP0 (JFIF) must stay first
        $kept = '';
        $pos = 2;

        while ($pos + 4 <= $length) {
            if ("\xFF" !== $jpeg[$pos]) {
                return $jpeg;
            }

            $marker = \ord($jpeg[$pos + 1]);
            if (0xFF === $marker) {
                ++$pos;  // fill byte
                continue;
            }

            if (0xDA === $marker) {
                $end = $this->findEndOfImage($jpeg, $pos);
                if (null === $end) {
                    return $jpeg;
                }

                // Anything after the main image's EOI (e.g. a camera's
                // embedded full-size preview, with its own EXIF) is dropped.
                return "\xFF\xD8".$leading.$this->orientationSegment($jpeg).$kept
                    .substr($jpeg, $pos, $end - $pos);
            }

            $segmentLength = unpack('n', $jpeg, $pos + 2)[1];
            if ($segmentLength < 2 || $pos + 2 + $segmentLength > $length) {
                return $jpeg;
            }
            $segment = substr($jpeg, $pos, 2 + $segmentLength);
            $pos += 2 + $segmentLength;

            if (0xE0 === $marker) {
                $leading .= $segment;
            } elseif ($this->keep($marker, $segment)) {
                $kept .= $segment;
            }
        }

        return $jpeg;
    }

    /**
     * Same read as PhotoThumbnailGenerator::readOrientation(), which runs on
     * the stripped file afterwards and must still find the tag.
     */
    public function readOrientation(string $jpeg): int
    {
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($jpeg));
        $orientation = (int) ($exif['Orientation'] ?? 1);

        return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    private function keep(int $marker, string $segment): bool
    {
        return match (true) {
            0xE2 === $marker => 'ICC_PROFILE' === substr($segment, 4, 11),  // APP2: ICC only, not MPF/FlashPix
            0xEE === $marker => true,                    // APP14 Adobe: needed to decode some colour spaces
            $marker >= 0xE1 && $marker <= 0xEF => false, // every other APPn: EXIF, XMP, IPTC, vendor blocks
            0xFE === $marker => false,                   // COM
            default => true,                             // DQT, SOF, DHT, DRI...: the image itself
        };
    }

    /**
     * Returns the offset just past the main image's EOI marker, walking
     * scans and the marker segments between them (progressive JPEGs have
     * several), or null if there isn't one.
     */
    private function findEndOfImage(string $jpeg, int $pos): ?int
    {
        $length = \strlen($jpeg);

        while ($pos + 1 < $length) {
            $marker = \ord($jpeg[$pos + 1]);
            if (0xD9 === $marker) {
                return $pos + 2;
            }
            if ($pos + 4 > $length) {
                return null;
            }
            $pos += 2 + unpack('n', $jpeg, $pos + 2)[1];

            if (0xDA !== $marker) {
                continue;
            }

            // Skip entropy-coded data: inside it, 0xFF is only ever followed
            // by 0x00 (stuffing), a restart marker 0xD0-0xD7, or more 0xFF fill.
            while (false !== ($pos = strpos($jpeg, "\xFF", $pos)) && $pos + 1 < $length) {
                $next = \ord($jpeg[$pos + 1]);
                if (0x00 === $next || 0xFF === $next || ($next >= 0xD0 && $next <= 0xD7)) {
                    $pos += 0xFF === $next ? 1 : 2;
                    continue;
                }
                break;
            }
            if (false === $pos || $pos + 1 >= $length) {
                return null;
            }
        }

        return null;
    }

    private function orientationSegment(string $jpeg): string
    {
        $orientation = $this->readOrientation($jpeg);
        if (1 === $orientation) {
            return '';
        }

        // A big-endian TIFF header plus a single IFD0 entry: tag 0x0112
        // (Orientation), type SHORT, count 1, no next IFD.
        $tiff = "MM\x00\x2A".pack('N', 8).pack('n', 1).pack('nnN', 0x0112, 3, 1).pack('nn', $orientation, 0).pack('N', 0);
        $payload = "Exif\x00\x00".$tiff;

        return "\xFF\xE1".pack('n', 2 + \strlen($payload)).$payload;
    }
}
