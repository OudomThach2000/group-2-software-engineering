<?php
/**
 * UC1 photo privacy: unit test for app/src/photos.php  (FR15, NFR3).
 *
 * Builds small JPEG, PNG and WebP files carrying hidden details (a GPS position, an owner's
 * name, a comment) and checks that strip_photo_metadata() removes them, keeps the picture
 * data byte for byte, keeps a JPEG's orientation, and refuses files that are not well formed.
 *
 * No database is needed. Run from the project root:
 *     php tests/photos_test.php
 * Exit code 0 = every check passed, 1 = at least one failed.
 */
require_once __DIR__ . '/../app/src/photos.php';

$failures = 0;

/** Print PASS or FAIL for one check, counting the failures. */
function check(string $description, $expected, $actual): void
{
    global $failures;
    if ($expected === $actual) {
        echo "PASS  $description\n";
        return;
    }
    $failures++;
    echo "FAIL  $description\n"
       . '      expected: ' . var_export($expected, true) . "\n"
       . '      actual:   ' . var_export($actual, true) . "\n";
}

/** One JPEG segment: marker and its data. */
function seg(int $marker, string $data): string
{
    return "\xFF" . chr($marker) . pack('n', strlen($data) + 2) . $data;
}

/** An EXIF block (little endian) with an orientation, the owner's name and a GPS pointer. */
function exif_block(int $orientation): string
{
    $entries = pack('vvVvv', 0x0112, 3, 1, $orientation, 0)       // Orientation
             . pack('vvVV', 0x013B, 2, 4, 0x00414E44)             // Artist "DNA" (inline)
             . pack('vvVV', 0x8825, 4, 1, 0);                     // GPS IFD pointer
    return "Exif\0\0" . "II\x2A\x00" . pack('V', 8) . pack('v', 3) . $entries . pack('V', 0)
         . 'GPS 11.5564 N 104.9282 E';
}

$scan = "\x12\x34\xFF\x00\x56\xFF\xD3\x78";   // picture data with an escaped FF and a restart marker
$jpegParts = [
    'jfif'  => seg(0xE0, "JFIF\0\x01\x01\0\0\x01\0\x01\0\0"),
    'exif'  => seg(0xE1, exif_block(6)),
    'xmp'   => seg(0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>owner Sok Dara</x:xmpmeta>"),
    'icc'   => seg(0xE2, "ICC_PROFILE\0\x01\x01profile"),
    'iptc'  => seg(0xED, "Photoshop 3.0\0city Phnom Penh"),
    'com'   => seg(0xFE, 'taken at home'),
    'dqt'   => seg(0xDB, "\0" . str_repeat("\x01", 64)),
    'sof'   => seg(0xC0, "\x08\0\x10\0\x10\x01\x01\x11\0"),
    'dht'   => seg(0xC4, "\0" . str_repeat("\0", 16)),
    'sos'   => seg(0xDA, "\x01\x01\0\0\x3F\0"),
];
$jpeg = "\xFF\xD8" . implode('', $jpegParts) . $scan . "\xFF\xD9" . 'APPENDED second picture with GPS';

// 1. JPEG.
$clean = strip_photo_metadata($jpeg, 'image/jpeg');
check('a JPEG with hidden details is accepted', true, is_string($clean));
$clean = (string)$clean;
foreach (['GPS 11.5564', 'Sok Dara', 'Phnom Penh', 'taken at home', 'APPENDED'] as $secret) {
    check("the JPEG no longer contains \"$secret\"", false, str_contains($clean, $secret));
}
check('the JPEG keeps JFIF, the colour profile, the tables, the frame and the picture data',
    "\xFF\xD8" . $jpegParts['jfif'] . seg(0xE1, "Exif\0\0" . "MM\0\x2A" . pack('N', 8) . pack('n', 1)
        . pack('nnN', 0x0112, 3, 1) . pack('n', 6) . "\0\0" . pack('N', 0))
        . $jpegParts['icc'] . $jpegParts['dqt'] . $jpegParts['sof'] . $jpegParts['dht'] . $jpegParts['sos']
        . $scan . "\xFF\xD9",
    $clean);
check('the orientation (6: phone held upright) is kept', 6,
    exif_orientation(substr($clean, strpos($clean, "Exif\0\0") + 6)));

$upright = "\xFF\xD8" . $jpegParts['jfif'] . seg(0xE1, exif_block(1)) . $jpegParts['sos'] . $scan . "\xFF\xD9";
check('a JPEG already the right way up gets no EXIF at all', false,
    str_contains((string)strip_photo_metadata($upright, 'image/jpeg'), 'Exif'));
check('a JPEG with no metadata is kept exactly as it is',
    "\xFF\xD8" . $jpegParts['dqt'] . $jpegParts['sos'] . $scan . "\xFF\xD9",
    strip_photo_metadata("\xFF\xD8" . $jpegParts['dqt'] . $jpegParts['sos'] . $scan . "\xFF\xD9", 'image/jpeg'));

// A progressive JPEG has tables and more scans after the first scan.
$progressive = "\xFF\xD8" . $jpegParts['sos'] . $scan . seg(0xC4, "\x10\xFF\xD9\x01") . $jpegParts['sos'] . $scan . "\xFF\xD9";
check('a progressive JPEG keeps all its scans, even a table containing the bytes FF D9',
    $progressive, strip_photo_metadata($progressive, 'image/jpeg'));

$broken = [
    'not a JPEG'                 => 'GIF89a',
    'cut short before the scan'  => "\xFF\xD8" . $jpegParts['jfif'],
    'cut short inside the scan'  => "\xFF\xD8" . $jpegParts['sos'] . $scan,
    'a segment longer than file' => "\xFF\xD8\xFF\xE1\x40\x00Exif",
    'end of image with no scan'  => "\xFF\xD8\xFF\xD9",
];
foreach ($broken as $what => $bytes) {
    check("a JPEG that is $what is refused", null, strip_photo_metadata($bytes, 'image/jpeg'));
}

// 2. PNG.
function chunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}
$ihdr = chunk('IHDR', pack('NN', 1, 1) . "\x08\x02\0\0\0");
$idat = chunk('IDAT', "\x78\x9c\x63\xf8\xcf\xc0\0\0\x03\x01\x01\0");
$iend = chunk('IEND', '');
$png  = "\x89PNG\r\n\x1A\n" . $ihdr . chunk('tEXt', "Author\0Sok Dara") . chunk('eXIf', 'GPS 11.5564')
      . chunk('iTXt', "Location\0\0\0\0\0Phnom Penh") . $idat . chunk('tIME', "\x07\xEA\x0C\x04\0\0\0") . $iend;
check('a PNG keeps only its picture chunks', "\x89PNG\r\n\x1A\n" . $ihdr . $idat . $iend,
    strip_photo_metadata($png, 'image/png'));
check('a PNG with no end chunk is refused', null,
    strip_photo_metadata("\x89PNG\r\n\x1A\n" . $ihdr . $idat, 'image/png'));

// 3. WebP.
function riff(string $type, string $data): string
{
    return $type . pack('V', strlen($data)) . $data . (strlen($data) % 2 ? "\0" : '');
}
$vp8x = riff('VP8X', "\x0C\0\0\0" . "\0\0\0\0\0\0");   // flags: EXIF and XMP present
$vp8l = riff('VP8L', "\x2F\0\0\0\0");                  // odd size, so padded
$body = $vp8x . $vp8l . riff('EXIF', 'GPS 11.5564') . riff('XMP ', '<owner>Sok Dara</owner>');
$webp = 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
$cleanBody = riff('VP8X', "\0\0\0\0" . "\0\0\0\0\0\0") . $vp8l;
check('a WebP loses its EXIF and XMP chunks and their flags, with the size corrected',
    'RIFF' . pack('V', 4 + strlen($cleanBody)) . 'WEBP' . $cleanBody, strip_photo_metadata($webp, 'image/webp'));
check('a file that is not a WebP is refused', null, strip_photo_metadata('RIFF0000WAVE', 'image/webp'));

// 4. Only the three allowed types.
check('any other type is refused', null, strip_photo_metadata('GIF89a', 'image/gif'));

// 5. The submit page saves the cleaned bytes, never the uploaded file as it came.
$submit = file_get_contents(__DIR__ . '/../app/public/submit.php');
check('submit.php cleans the photo before saving it', true, str_contains($submit, 'strip_photo_metadata('));
check('submit.php no longer moves the uploaded file as it is', false, str_contains($submit, 'move_uploaded_file('));

if ($failures > 0) {
    echo "\n$failures check(s) failed.\n";
    exit(1);
}
echo "\nAll checks passed.\n";
