<?php

use App\Util\Media\Palette;

function palettePixels(array $bands, int $size = 60): array
{
    $rows = [];

    for ($y = 0; $y < $size; $y++) {
        $row = [];

        foreach ($bands as [$color, $share]) {
            $row = [...$row, ...array_fill(0, (int) round($size * $share), $color)];
        }

        $rows[] = $row;
    }

    return $rows;
}

function paletteColors(?string $palette): array
{
    return str_split((string) $palette, 6);
}

it('returns the color of a flat image', function (array $color, string $hex) {
    expect(Palette::fromPixels(palettePixels([[$color, 1]])))->toBe($hex);
})->with([
    'red' => [[227, 32, 18], 'e32012'],
    'blue' => [[51, 102, 204], '3366cc'],
    'green' => [[22, 99, 36], '166324'],
    'pure yellow' => [[255, 255, 0], 'ffff00'],
]);

it('puts the strongest color first and keeps three at most', function () {
    $palette = Palette::fromPixels(palettePixels([
        [[227, 32, 18], 0.4],
        [[22, 99, 200], 0.3],
        [[20, 140, 40], 0.2],
        [[240, 200, 20], 0.1],
    ]));

    expect(paletteColors($palette))->toHaveCount(3)
        ->and(paletteColors($palette)[0])->toBe('e32012')
        ->and(strlen($palette))->toBeLessThanOrEqual(Palette::LENGTH);
});

it('finds a small bright subject on a grey background', function () {
    $palette = Palette::fromPixels(palettePixels([
        [[150, 150, 150], 0.9],
        [[227, 32, 18], 0.1],
    ]));

    expect($palette)->toBe('e32012');
});

it('counts shades of one color once', function () {
    $palette = Palette::fromPixels(palettePixels([
        [[227, 32, 18], 0.5],
        [[190, 28, 16], 0.3],
        [[150, 20, 12], 0.2],
    ]));

    expect(paletteColors($palette))->toHaveCount(1);
});

it('falls back to grey when there is no color', function (array $color, string $hex) {
    expect(Palette::fromPixels(palettePixels([[$color, 1]])))->toBe($hex);
})->with([
    'black' => [[0, 0, 0], '000000'],
    'white' => [[255, 255, 255], 'ffffff'],
    'grey' => [[128, 128, 128], '808080'],
]);

it('handles a single pixel and an empty image', function () {
    expect(Palette::fromPixels([[[227, 32, 18]]]))->toBe('e32012')
        ->and(Palette::fromPixels([]))->toBeNull()
        ->and(Palette::fromPixels([[]]))->toBeNull();
});
