<?php

use App\Models\ActorKey;
use App\Models\Profile;
use App\Services\ActorKeyService;
use App\Util\ActivityPub\Signatures\KeyMaterial;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('actor_keys')) {
            return;
        }

        ActorKey::whereNotNull('private_key')
            ->whereIn('algorithm', ['ml-dsa-44', 'ml-dsa-65', 'ml-dsa-87'])
            ->chunkById(200, function ($keys) {
                foreach ($keys as $key) {
                    $multibase = KeyMaterial::toMultibase((string) $key->public_key);

                    if ($multibase !== null && $multibase !== $key->public_key_multibase) {
                        $key->forceFill(['public_key_multibase' => $multibase])->save();
                    }

                    if ($key->profile_id === null) {
                        ActorKeyService::flushLocal(null);

                        continue;
                    }

                    if ($profile = Profile::find($key->profile_id)) {
                        ActorKeyService::flushLocal($profile);
                    }
                }
            });
    }

    public function down(): void {}
};
