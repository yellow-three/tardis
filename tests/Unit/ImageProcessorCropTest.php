<?php

declare(strict_types=1);

use Tardis\Media\ImageProcessor;

beforeEach(function () {
    if (! app(ImageProcessor::class)->available()) {
        $this->markTestSkipped('The GD extension is not installed.');
    }
});

/** Encode a GD canvas in one of the formats the processor writes back. */
function cropTestEncode(GdImage $image, string $mimeType): string
{
    ob_start();

    match ($mimeType) {
        'image/jpeg' => imagejpeg($image, null, 90),
        'image/png' => imagepng($image),
        'image/webp' => imagewebp($image, null, 90),
        'image/gif' => imagegif($image),
    };

    return (string) ob_get_clean();
}

/** A solid image of the given size, encoded for the format under test. */
function cropTestImage(string $mimeType, int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));

    try {
        return cropTestEncode($image, $mimeType);
    } finally {
        imagedestroy($image);
    }
}

function cropTestSize(string $bytes): array
{
    $info = getimagesizefromstring($bytes);

    return [$info[0], $info[1]];
}

test('crop returns exactly the requested box', function (string $mimeType) {
    $processor = app(ImageProcessor::class);

    $cropped = $processor->crop(cropTestImage($mimeType, 120, 90), $mimeType, 10, 20, 30, 40);

    expect($cropped)->not->toBeNull()
        ->and(cropTestSize($cropped))->toBe([30, 40]);
})->with(['image/jpeg', 'image/png']);

test('crop keeps PNG transparency', function () {
    $processor = app(ImageProcessor::class);

    $image = imagecreatetruecolor(40, 40);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, 0, 0, 9, 9, imagecolorallocatealpha($image, 255, 0, 0, 0));
    $png = cropTestEncode($image, 'image/png');
    imagedestroy($image);

    $cropped = $processor->crop($png, 'image/png', 20, 20, 10, 10);

    expect($cropped)->not->toBeNull();

    $out = imagecreatefromstring((string) $cropped);
    $pixel = imagecolorat($out, 5, 5);

    // The top byte of a GD truecolor pixel holds the 7-bit alpha channel:
    // 127 is fully transparent, 0 fully opaque.
    expect(($pixel >> 24) & 0x7F)->toBe(127);
});

test('crop refuses a box outside the image or with invalid bounds', function () {
    $processor = app(ImageProcessor::class);
    $png = cropTestImage('image/png', 100, 80);

    expect($processor->crop($png, 'image/png', 81, 0, 20, 20))->toBeNull()
        ->and($processor->crop($png, 'image/png', 0, 61, 20, 20))->toBeNull()
        ->and($processor->crop($png, 'image/png', -1, 0, 20, 20))->toBeNull()
        ->and($processor->crop($png, 'image/png', 0, 0, 0, 20))->toBeNull();
});

test('crop refuses GIF and formats GD cannot read', function () {
    $processor = app(ImageProcessor::class);

    expect($processor->crop(cropTestImage('image/gif', 40, 40), 'image/gif', 0, 0, 10, 10))->toBeNull()
        ->and($processor->crop('<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml', 0, 0, 10, 10))->toBeNull()
        ->and($processor->crop('not an image', 'image/png', 0, 0, 10, 10))->toBeNull();
});

test('dimensions reads the real size from the bytes', function () {
    $processor = app(ImageProcessor::class);

    expect($processor->dimensions(cropTestImage('image/jpeg', 33, 21)))->toBe([33, 21])
        ->and($processor->dimensions('not an image'))->toBeNull();
});
