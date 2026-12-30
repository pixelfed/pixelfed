<?php

use App\Http\Controllers\AdminController;
use App\Models\AutospamCustomTokens;
use App\Models\Instance;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

uses(LazilyRefreshDatabase::class);

describe('admin instance create', function () {
    it('stores false for flags that are not sent', function () {
        $request = Request::create('/i/admin/api/instances/create', 'POST', [
            'domain' => 'flags.example',
        ]);

        app(AdminController::class)->postInstanceCreateNewApi($request);

        $instance = Instance::whereDomain('flags.example')->firstOrFail();
        expect((int) $instance->banned)->toBe(0);
        expect((int) $instance->auto_cw)->toBe(0);
        expect((int) $instance->unlisted)->toBe(0);
    });

    it('stores true for flags sent as booleans', function () {
        $request = Request::create('/i/admin/api/instances/create', 'POST', [
            'domain' => 'banned.example',
            'banned' => true,
            'auto_cw' => 1,
            'unlisted' => '1',
        ]);

        app(AdminController::class)->postInstanceCreateNewApi($request);

        $instance = Instance::whereDomain('banned.example')->firstOrFail();
        expect((int) $instance->banned)->toBe(1);
        expect((int) $instance->auto_cw)->toBe(1);
        expect((int) $instance->unlisted)->toBe(1);
    });
});

describe('autospam custom tokens', function () {
    it('falls back to the column defaults when weight and active are not sent', function () {
        $request = Request::create('/i/admin/api/autospam/tokens/store', 'POST', [
            'token' => 'free-money',
            'category' => 'spam',
        ]);

        app(AdminController::class)->saveNewAutospamCustomTokensApi($request);

        $token = AutospamCustomTokens::whereToken('free-money')->firstOrFail();
        expect((int) $token->weight)->toBe(1);
        expect((int) $token->active)->toBe(0);
    });

    it('rejects a non numeric weight', function () {
        $request = Request::create('/i/admin/api/autospam/tokens/store', 'POST', [
            'token' => 'bad-weight',
            'weight' => ['1'],
            'category' => 'spam',
            'active' => true,
        ]);

        app(AdminController::class)->saveNewAutospamCustomTokensApi($request);
    })->throws(ValidationException::class);
});
