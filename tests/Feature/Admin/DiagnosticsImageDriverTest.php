<?php

use App\Services\Admin\DiagnosticsService;
use App\Util\Media\ImageDriverManager;

function imageDiagnostics(): array
{
    $method = new ReflectionMethod(DiagnosticsService::class, 'media');
    $method->setAccessible(true);

    foreach ($method->invoke(null) as $check) {
        if (($check['key'] ?? null) === 'image') {
            return $check;
        }
    }

    throw new RuntimeException('image check not found');
}

it('reports a working vips driver as ok', function () {
    if (! ImageDriverManager::isAvailable('vips')) {
        $this->markTestSkipped('libvips cannot boot in this environment');
    }
    config(['image.driver' => 'vips']);

    expect(imageDiagnostics()['state'])->toBe('ok');
});

it('warns when the configured driver is missing but vips works', function (string $driver) {
    if (extension_loaded($driver)) {
        $this->markTestSkipped("ext-$driver is loaded");
    }
    if (! ImageDriverManager::isAvailable('vips')) {
        $this->markTestSkipped('libvips cannot boot in this environment');
    }
    config(['image.driver' => $driver]);

    $check = imageDiagnostics();

    expect($check['state'])->toBe('warn')
        ->and($check['hint'])->toContain('IMAGE_DRIVER=vips');
})->with(['imagick', 'gd']);
