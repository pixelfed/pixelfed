<?php

use Illuminate\Http\UploadedFile;
use Jcupitt\Vips\Image;

/*
| Image fixtures built with libvips so the test suite does not need ext-gd.
*/

function fixtureSolid(int $width, int $height, array $rgb, int $alpha = 255): Image
{
    $bands = $alpha === 255 ? $rgb : [...$rgb, $alpha];

    return Image::black($width, $height, ['bands' => count($bands)])
        ->newFromImage($bands)
        ->copy(['interpretation' => 'srgb']);
}

function fixtureJpeg(int $width, int $height): string
{
    $im = fixtureSolid($width, $height, [51, 102, 204]);
    $im = $im->draw_rect([220, 30, 30], 0, 0, intdiv($width, 4) + 1, intdiv($height, 4) + 1, ['fill' => true]);

    return $im->writeToBuffer('.jpg', ['Q' => 90]);
}

function fixturePng(int $width, int $height): string
{
    $im = fixtureSolid($width, $height, [0, 0, 0], 0);
    $im = $im->draw_circle([30, 200, 90, 255], intdiv($width, 2), intdiv($height, 2), intdiv(min($width, $height), 4), ['fill' => true]);

    return $im->writeToBuffer('.png');
}

function fixtureGifStill(int $width, int $height): string
{
    return fixtureGif($width, $height, [[51, 153, 102]]);
}

function fixtureGifAnimated(int $width, int $height, bool $transparent = false): string
{
    return fixtureGif($width, $height, [[204, 51, 51], [51, 102, 204]], $transparent ? intdiv($width, 2) : 0);
}

/**
 * Encodes a GIF in pure PHP because libvips may be built without a GIF saver.
 * Each frame is a solid colour from column $left to the right edge; columns
 * left of it are transparent. Pixels are written as uncompressed 8-bit LZW
 * codes, with a clear code before the dictionary would grow past 8 bits.
 *
 * @param  array<int, array{int, int, int}>  $colors  one colour per frame
 */
function fixtureGif(int $width, int $height, array $colors, int $left = 0): string
{
    $animated = count($colors) > 1;
    $palette = array_merge([[0, 0, 0]], $colors);
    $table = '';
    for ($i = 0; $i < 128; $i++) {
        $table .= pack('C3', ...($palette[$i] ?? [0, 0, 0]));
    }

    $gif = 'GIF89a'.pack('vvCCC', $width, $height, 0xF6, 0, 0).$table;

    if ($animated) {
        $gif .= "\x21\xFF\x0BNETSCAPE2.0\x03\x01".pack('v', 0)."\x00";
    }

    foreach ($colors as $index => $rgb) {
        $transparent = $left > 0;
        $gif .= "\x21\xF9\x04".pack('CvC', ($animated ? 0x08 : 0) | ($transparent ? 0x01 : 0), $animated ? 20 : 0, 0)."\x00";
        $gif .= "\x2C".pack('vvvvC', 0, 0, $width, $height, 0);

        $codes = '';
        $run = 0;
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($run % 126 === 0) {
                    $codes .= chr(128);
                }
                $codes .= chr($x < $left ? 0 : $index + 1);
                $run++;
            }
        }
        $codes .= chr(129);

        $gif .= chr(7);
        foreach (str_split($codes, 255) as $block) {
            $gif .= chr(strlen($block)).$block;
        }
        $gif .= "\x00";
    }

    return $gif."\x3B";
}

/**
 * Drop-in for UploadedFile::fake()->image(), which requires ext-gd.
 */
function fixtureUpload(string $name, int $width = 10, int $height = 10): UploadedFile
{
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'png';
    $suffix = $extension === 'jpeg' ? '.jpg' : '.'.$extension;

    return UploadedFile::fake()->createWithContent($name, fixtureSolid($width, $height, [0, 0, 0])->writeToBuffer($suffix));
}

/**
 * @return array{red: int, green: int, blue: int, alpha: int} alpha is 0 (transparent) to 255 (opaque)
 */
function fixturePixel(string $bytes, int $x, int $y): array
{
    $im = Image::newFromBuffer($bytes);

    if ($im->bands < 4) {
        $im = $im->bandjoin(255);
    }

    [$red, $green, $blue, $alpha] = $im->getpoint($x, $y);

    return ['red' => (int) $red, 'green' => (int) $green, 'blue' => (int) $blue, 'alpha' => (int) $alpha];
}
