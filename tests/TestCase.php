<?php

namespace Tests;

use App\Util\ActivityPub\KeyPair;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedCommands;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedEvents;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Sleep;

abstract class TestCase extends BaseTestCase
{
    use WithCachedCommands, WithCachedConfig, WithCachedEvents, WithCachedRoutes;

    private const KEY_PAIR_POOL_SIZE = 8;

    private static array $keyPairPool = [];

    private static int $keyPairCursor = 0;

    public function createApplication()
    {
        $this->useParallelRedisDatabase();

        $app = parent::createApplication();

        Hash::driver('bcrypt')->setRounds(4);

        return $app;
    }

    protected function useParallelRedisDatabase(): void
    {
        $token = $_SERVER['TEST_TOKEN'] ?? getenv('TEST_TOKEN');

        if (! is_string($token) && ! is_int($token)) {
            return;
        }

        if (! ctype_digit((string) $token) || (int) $token < 1) {
            return;
        }

        $database = (string) (((int) $token - 1) % 16);
        $_SERVER['REDIS_DB'] = $_ENV['REDIS_DB'] = $database;
        putenv("REDIS_DB={$database}");
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        Sleep::fake();

        config(['snowflake.datacenter_id' => 1, 'snowflake.worker_id' => 1]);

        KeyPair::generateUsing(static fn (): array => self::pooledKeyPair());
    }

    protected function tearDown(): void
    {
        KeyPair::generateUsing(null);

        parent::tearDown();
    }

    private static function pooledKeyPair(): array
    {
        if (count(self::$keyPairPool) < self::KEY_PAIR_POOL_SIZE) {
            return self::$keyPairPool[] = KeyPair::create();
        }

        return self::$keyPairPool[self::$keyPairCursor++ % self::KEY_PAIR_POOL_SIZE];
    }
}
