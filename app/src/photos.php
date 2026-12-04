<?php
/**
 * Removing the hidden details from an uploaded photo before it is kept  (UC1, FR15, NFR3).
 *
 * A photo taken with a phone carries EXIF, XMP and IPTC details: often the GPS position
 * where it was taken (for a resident reporting from home, their home), the phone model,
 * the owner's name and the time. Staff and anyone with the photo's address could read them,
 * so they are taken out here, before the photo is saved.
 *
 * Only the container is rewritten; the picture data itself is copied byte for byte, so no
 * image library (GD, Imagick) is needed and the quality does not change. In a JPEG the one
 * detail kept is the orientation, rebuilt on its own, because without it a photo taken with
 * the phone held upright would show sideways.
 *
 * Tested by tests/photos_test.php.
 */

/**
 * The photo without its EXIF, XMP, IPTC, comments and text chunks, or null when the file
 * is not a well-formed JPEG, PNG or WebP of the type given (then it must not be saved).
 */
function strip_photo_metadata(string $bytes, string $mime): ?string
{
    switch ($mime) {
        case 'image/jpeg': return strip_jpeg_metadata($bytes);
        case 'image/png':  return strip_png_metadata($bytes);
        case 'image/webp': return strip_webp_metadata($bytes);
        default:           return null;
    }
}

/** JPEG: keep the picture segments, JFIF (APP0), the colour profile and Adobe (APP14). */
function strip_jpeg_metadata(string $bytes): ?string
{
    $len = strlen($bytes);
    if ($len < 4 || substr($bytes, 0, 2) !== "\xFF\xD8") {
        return null;
    }
    $out = "\xFF\xD8";
    $orientation = null;
    $pos = 2;
    while (true) {
        // Each segment starts with 0xFF and a marker byte; extra 0xFF bytes are padding.
        if ($pos >= $len || $bytes[$pos] !== "\xFF") {
            return null;
        }
        while ($pos < $len && $bytes[$pos] === "\xFF") {
            $pos++;
        }
        if ($pos >= $len) {
            return null;
        }
        $marker = ord($bytes[$pos]);
        $pos++;
        if ($marker === 0xD9) {                                      // end of image, no picture
            return null;
        }
        if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {   // markers with no length
            $out .= "\xFF" . chr($marker);
            continue;
        }
        if ($pos + 2 > $len) {
            return null;
        }
        $segLen = unpack('n', substr($bytes, $pos, 2))[1];
        if ($segLen < 2 || $pos + $segLen > $len) {
            return null;
        }
        $data = substr($bytes, $pos + 2, $segLen - 2);
        $segment = "\xFF" . chr($marker) . substr($bytes, $pos, $segLen);
        $pos += $segLen;

        if ($marker === 0xDA) {
            // Start of scan: the picture data follows. Keep everything up to the end of
            // image marker, and drop whatever a phone appended after it (a second picture
            // with its own EXIF, for example).
            $end = jpeg_end_of_image($bytes, $pos);
            if ($end === null) {
                return null;
            }
            $kept = ($orientation !== null && $orientation !== 1) ? jpeg_orientation_segment($orientation) : '';
            // The orientation goes right after JFIF (APP0) or, without one, after SOI.
            $afterApp0 = (substr($out, 2, 2) === "\xFF\xE0") ? 4 + unpack('n', substr($out, 4, 2))[1] : 2;
            return substr($out, 0, $afterApp0) . $kept . substr($out, $afterApp0)
                 . $segment . substr($bytes, $pos, $end - $pos);
        }
        if ($marker === 0xE1) {                                      // APP1: EXIF or XMP
            if (strncmp($data, "Exif\0\0", 6) === 0) {
                $orientation = exif_orientation(substr($data, 6)) ?? $orientation;
            }
            continue;
        }
        if ($marker === 0xE2 && strncmp($data, "ICC_PROFILE\0", 12) === 0) {
            $out .= $segment;                                        // colour profile: keep
            continue;
        }
        if (($marker >= 0xE1 && $marker <= 0xED) || $marker === 0xEF || $marker === 0xFE) {
            continue;                                                // other APPn, IPTC, comments
        }
        $out .= $segment;                                            // APP0, APP14, tables, frame
    }
}

/** The offset just after the end of image marker (FF D9) of the scan starting at $pos. */
function jpeg_end_of_image(string $bytes, int $pos): ?int
{
    $len = strlen($bytes);
    while (($pos = strpos($bytes, "\xFF", $pos)) !== false && $pos + 1 < $len) {
        $next = ord($bytes[$pos + 1]);
        if ($next === 0xD9) {
            return $pos + 2;
        }
        // FF 00 is an escaped data byte, FF FF padding, FF D0-D7 restart markers. Any other
        // marker (a progressive JPEG's next tables and scan) is part of the picture too and
        // is stepped over by its length, so its contents are not read as picture data.
        if ($next === 0xFF) {
            $pos += 1;
        } elseif ($next === 0x00 || $next === 0x01 || ($next >= 0xD0 && $next <= 0xD7)) {
            $pos += 2;
        } elseif ($pos + 4 <= $len) {
            $pos += 2 + unpack('n', substr($bytes, $pos + 2, 2))[1];
        } else {
            return null;
        }
    }
    return null;
}

/** The Orientation value (1-8) in an EXIF block (a TIFF structure), or null. */
function exif_orientation(string $tiff): ?int
{
    if (strlen($tiff) < 8) {
        return null;
    }
    $order = substr($tiff, 0, 2);
    if ($order !== 'II' && $order !== 'MM') {
        return null;
    }
    $u16 = fn(int $at) => unpack($order === 'II' ? 'v' : 'n', substr($tiff, $at, 2))[1];
    $u32 = fn(int $at) => unpack($order === 'II' ? 'V' : 'N', substr($tiff, $at, 4))[1];
    $ifd = $u32(4);
    if ($ifd + 2 > strlen($tiff)) {
        return null;
    }
    $count = $u16($ifd);
    for ($i = 0; $i < $count; $i++) {
        $entry = $ifd + 2 + 12 * $i;
        if ($entry + 12 > strlen($tiff)) {
            return null;
        }
        if ($u16($entry) === 0x0112 && $u16($entry + 2) === 3) {   // Orientation, SHORT
            $value = $u16($entry + 8);
            return ($value >= 1 && $value <= 8) ? $value : null;
        }
    }
    return null;
}

/** An APP1 segment with an EXIF block holding nothing but the orientation. */
function jpeg_orientation_segment(int $orientation): string
{
    $tiff = "MM\x00\x2A" . pack('N', 8)                      // big endian, IFD0 at offset 8
          . pack('n', 1)                                      // one entry
          . pack('nnN', 0x0112, 3, 1) . pack('n', $orientation) . "\0\0"
          . pack('N', 0);                                     // no next IFD
    $payload = "Exif\0\0" . $tiff;
    return "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
}

/** PNG: drop the text, EXIF and time chunks; keep the rest as it is. */
function strip_png_metadata(string $bytes): ?string
{
    $signature = "\x89PNG\r\n\x1A\n";
    if (strncmp($bytes, $signature, 8) !== 0) {
        return null;
    }
    $drop = ['tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME'];
    $out = $signature;
    $pos = 8;
    $len = strlen($bytes);
    while ($pos + 12 <= $len) {
        $dataLen = unpack('N', substr($bytes, $pos, 4))[1];
        $type = substr($bytes, $pos + 4, 4);
        $chunkLen = 12 + $dataLen;
        if ($pos + $chunkLen > $len) {
            return null;
        }
        if (!in_array($type, $drop, true)) {
            $out .= substr($bytes, $pos, $chunkLen);
        }
        $pos += $chunkLen;
        if ($type === 'IEND') {
            return $out;
        }
    }
    return null;                                              // no IEND: cut short
}

/** WebP: drop the EXIF and XMP chunks and clear their flags in the VP8X header. */
function strip_webp_metadata(string $bytes): ?string
{
    if (strlen($bytes) < 12 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') {
        return null;
    }
    $end = min(strlen($bytes), 8 + unpack('V', substr($bytes, 4, 4))[1]);
    $body = '';
    $pos = 12;
    while ($pos + 8 <= $end) {
        $type = substr($bytes, $pos, 4);
        $size = unpack('V', substr($bytes, $pos + 4, 4))[1];
        $chunkLen = 8 + $size + ($size & 1);                   // chunks are padded to even
        if ($pos + 8 + $size > $end) {
            return null;
        }
        $chunk = substr($bytes, $pos, min($chunkLen, $end - $pos));
        if ($type === 'VP8X' && $size >= 1) {
            $chunk[8] = chr(ord($chunk[8]) & ~0x0C);           // no EXIF (0x08), no XMP (0x04)
        }
        if ($type !== 'EXIF' && $type !== 'XMP ') {
            $body .= $chunk;
        }
        $pos += $chunkLen;
    }
    if ($body === '') {
        return null;
    }
    return 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
}
