<?php

use App\Util\Media\ColorName;

it('names colors', function (string $hex, string $name) {
    expect(ColorName::of($hex))->toBe($name);
})->with([
    ['e32012', 'red'],
    ['ff6a2d', 'orange'],
    ['ffb01f', 'orange'],
    ['ffd23f', 'yellow'],
    ['a6cc46', 'lime'],
    ['166324', 'green'],
    ['1fbdae', 'teal'],
    ['3dcde3', 'aqua'],
    ['3366cc', 'blue'],
    ['5d35ab', 'purple'],
    ['ff5f9a', 'pink'],
    ['808080', 'grey'],
    ['000000', 'grey'],
    ['ffffff', 'grey'],
]);

it('only uses names from the list', function () {
    for ($red = 0; $red < 256; $red += 51) {
        for ($green = 0; $green < 256; $green += 51) {
            for ($blue = 0; $blue < 256; $blue += 51) {
                expect(ColorName::NAMES)->toContain(ColorName::of(sprintf('%02x%02x%02x', $red, $green, $blue)));
            }
        }
    }
});

it('sorts colors by hue with greys last', function () {
    expect(ColorName::sort(['808080', '3366cc', '111111', 'e32012', '166324']))
        ->toBe(['e32012', '166324', '3366cc', '808080', '111111']);
});
