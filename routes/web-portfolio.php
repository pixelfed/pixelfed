<?php

use App\Http\Controllers\Api\V1Dot2\PortfolioController as PortfolioApiController;
use App\Http\Controllers\PortfolioController;
use App\Services\PortfolioService;
use Illuminate\Support\Facades\Route;

Route::domain(config('portfolio.domain'))->group(function () {
    if (PortfolioService::usesSeparateDomain()) {
        Route::prefix('api/v1.2/portfolio')->group(function () {
            Route::get('{username}', [PortfolioApiController::class, 'show'])->where('username', '[A-Za-z0-9_.-]+');
            Route::get('{username}/posts', [PortfolioApiController::class, 'posts'])->where('username', '[A-Za-z0-9_.-]+');
            Route::get('{username}/posts/{id}', [PortfolioApiController::class, 'post'])->where('username', '[A-Za-z0-9_.-]+')->whereNumber('id');
        });
    }

    Route::prefix(PortfolioService::basePath())->group(function () {
        Route::get('/', [PortfolioController::class, 'index']);
        Route::get('settings', [PortfolioController::class, 'settings']);
        Route::get('{username}', [PortfolioController::class, 'show'])->where('username', '[A-Za-z0-9_.-]+');
        Route::get('{username}/cv', [PortfolioController::class, 'showCv'])->where('username', '[A-Za-z0-9_.-]+');
        Route::get('{username}/c/{gallery}', [PortfolioController::class, 'showGallery'])->where('username', '[A-Za-z0-9_.-]+')->whereNumber('gallery');
        Route::get('{username}/{id}', [PortfolioController::class, 'showPost'])->where('username', '[A-Za-z0-9_.-]+')->whereNumber('id');
    });
});
