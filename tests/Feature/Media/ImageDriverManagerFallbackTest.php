<?php

use App\Util\Media\ImageDriverManager;
use App\Util\Media\ImageDriverUnavailableException;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Drivers\Vips\Driver as VipsDriver;

beforeEach(function () {
    ImageDriverManager::flush();
});

afterEach(function () {
    ImageDriverManager::flush();
});

function skipWithoutVips(): void
{
    if (! ImageDriverManager::isAvailable('vips')) {
        test()->markTestSkipped('libvips cannot boot in this environment');
    }
}

it('always offers vips as a fallback candidate', function (string $driver) {
    expect(ImageDriverManager::candidateDrivers($driver))->toContain('vips');
})->with(['gd', 'imagick', 'bogus']);

it('tries vips first when it is configured', function () {
    expect(ImageDriverManager::candidateDrivers('vips')[0])->toBe('vips');
});

it('resolves unknown or empty driver names to vips', function (string $name) {
    expect(ImageDriverManager::getDriverClass($name))->toBe(VipsDriver::class);
})->with(['bogus', '']);

it('falls back to vips when imagick is configured but not loaded', function () {
    skipWithoutVips();
    if (extension_loaded('imagick')) {
        $this->markTestSkipped('ext-imagick is loaded');
    }
    config(['image.driver' => 'imagick']);
    Log::spy();

    expect(ImageDriverManager::createImageManager()->driver)->toBeInstanceOf(VipsDriver::class);
});

it('falls back to vips when gd is configured but not loaded', function () {
    skipWithoutVips();
    if (extension_loaded('gd')) {
        $this->markTestSkipped('ext-gd is loaded');
    }
    config(['image.driver' => 'gd']);
    Log::spy();

    expect(ImageDriverManager::createImageManager()->driver)->toBeInstanceOf(VipsDriver::class);
});

it('uses gd or imagick when configured and loaded', function (string $driver, string $class) {
    if (! extension_loaded($driver)) {
        $this->markTestSkipped("ext-$driver is not loaded");
    }
    config(['image.driver' => $driver]);
    Log::spy();

    expect(ImageDriverManager::createImageManager()->driver)->toBeInstanceOf($class);
    Log::shouldNotHaveReceived('error');
})->with([
    'gd' => ['gd', GdDriver::class],
    'imagick' => ['imagick', ImagickDriver::class],
]);

it('logs one error naming the driver, reason, driver used and the fix', function () {
    skipWithoutVips();
    if (extension_loaded('imagick')) {
        $this->markTestSkipped('ext-imagick is loaded');
    }
    config(['image.driver' => 'imagick']);
    Log::spy();

    ImageDriverManager::createImageManager();
    ImageDriverManager::createImageManager();

    Log::shouldHaveReceived('error')->once()->withArgs(function ($message) {
        return str_contains($message, '"imagick"')
            && str_contains($message, 'vips')
            && str_contains($message, 'Reason:')
            && str_contains($message, 'install the imagick extension')
            && str_contains($message, 'IMAGE_DRIVER=vips');
    });
    Log::shouldNotHaveReceived('warning');
});

it('logs again when a different driver is configured', function () {
    skipWithoutVips();
    if (extension_loaded('imagick') || extension_loaded('gd')) {
        $this->markTestSkipped('needs both gd and imagick to be missing');
    }
    Log::spy();

    config(['image.driver' => 'imagick']);
    ImageDriverManager::createImageManager();
    config(['image.driver' => 'gd']);
    ImageDriverManager::createImageManager();

    Log::shouldHaveReceived('error')->twice();
});

it('does not log when the configured driver works', function () {
    skipWithoutVips();
    config(['image.driver' => 'vips']);
    Log::spy();

    ImageDriverManager::createImageManager();

    Log::shouldNotHaveReceived('error');
});

it('logs an error and throws a generic exception when no driver can run', function () {
    if (ImageDriverManager::isAvailable('vips') || extension_loaded('gd') || extension_loaded('imagick')) {
        $this->markTestSkipped('a driver is available in this environment');
    }
    config(['image.driver' => 'gd']);
    Log::spy();

    try {
        ImageDriverManager::createImageManager();
        $this->fail('Expected ImageDriverUnavailableException');
    } catch (ImageDriverUnavailableException $e) {
        expect($e->getMessage())->toBe(ImageDriverUnavailableException::MESSAGE)
            ->and($e->getMessage())->not->toContain('gd');
    }

    Log::shouldHaveReceived('error')->once()->withArgs(fn ($m) => str_contains($m, '"gd"') && str_contains($m, 'IMAGE_DRIVER'));
});

it('stays strict when a driver is requested explicitly', function () {
    if (extension_loaded('imagick')) {
        $this->markTestSkipped('ext-imagick is loaded');
    }

    expect(fn () => ImageDriverManager::createImageManager([], 'imagick'))->toThrow(Throwable::class);
});

it('reports availability per driver', function () {
    if (! extension_loaded('imagick')) {
        expect(ImageDriverManager::isAvailable('imagick'))->toBeFalse();
    }
    if (! extension_loaded('gd')) {
        expect(ImageDriverManager::isAvailable('gd'))->toBeFalse();
    }
    skipWithoutVips();
    expect(ImageDriverManager::isAvailable('vips'))->toBeTrue();
});

it('renders the unavailable exception as a generic 503', function () {
    $response = (new ImageDriverUnavailableException(new RuntimeException('ext-gd missing at /var/www/x.php')))->render();

    expect($response->getStatusCode())->toBe(503)
        ->and($response->getData(true))->toBe(['error' => ImageDriverUnavailableException::MESSAGE]);
});
