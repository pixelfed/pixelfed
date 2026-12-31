<?php

use App\Models\AutospamCustomTokens;
use App\Models\Instance;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    actingAsAdminApi();
});

describe('admin server create', function () {
    it('stores each flag as sent', function (array $flags, array $stored) {
        $this->postJson('/api/v1.2/admin/servers', ['domain' => 'flags.example', ...$flags])
            ->assertCreated();

        $instance = Instance::whereDomain('flags.example')->firstOrFail();

        expect([(int) $instance->banned, (int) $instance->unlisted, (int) $instance->auto_cw])->toBe($stored);
    })->with([
        'booleans' => [['blocked' => true, 'unlisted' => false, 'sensitive' => false], [1, 0, 0]],
        'numbers' => [['blocked' => 0, 'unlisted' => 1, 'sensitive' => 1], [0, 1, 1]],
        'strings' => [['blocked' => '1', 'unlisted' => '0', 'sensitive' => '1'], [1, 0, 1]],
    ]);

    it('needs every flag and at least one restriction', function () {
        $this->postJson('/api/v1.2/admin/servers', ['domain' => 'flags.example'])
            ->assertJsonValidationErrors(['blocked', 'unlisted', 'sensitive']);

        $this->postJson('/api/v1.2/admin/servers', ['domain' => 'flags.example', 'blocked' => false, 'unlisted' => false, 'sensitive' => false])
            ->assertUnprocessable();

        expect(Instance::whereDomain('flags.example')->exists())->toBeFalse();
    });
});

describe('autospam words', function () {
    it('stores the weight and active flag', function () {
        $this->postJson('/api/v1.2/admin/autospam/words', ['token' => 'free-money', 'category' => 'spam', 'weight' => 3, 'active' => false])
            ->assertCreated();

        $token = AutospamCustomTokens::whereToken('free-money')->firstOrFail();

        expect((int) $token->weight)->toBe(3)
            ->and((int) $token->active)->toBe(0);
    });

    it('rejects a non numeric weight', function () {
        $this->postJson('/api/v1.2/admin/autospam/words', ['token' => 'bad-weight', 'category' => 'spam', 'weight' => ['1'], 'active' => true])
            ->assertJsonValidationErrors('weight');

        expect(AutospamCustomTokens::count())->toBe(0);
    });
});
