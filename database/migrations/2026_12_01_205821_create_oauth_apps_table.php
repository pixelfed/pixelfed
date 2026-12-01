<?php

use App\Services\OauthAppService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_apps', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 191);
            $table->string('website', 191)->nullable()->index();
            $table->string('redirect', 1000)->nullable();
            $table->string('status', 16)->default('approved')->index();
            $table->boolean('builtin')->default(false);
            $table->string('scopes', 64)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedInteger('people')->default(0)->index();
            $table->timestamp('people_at')->nullable();
            $table->timestamp('last_used_at')->nullable()->index();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index('name');
            $table->index('created_at');
        });

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->unsignedBigInteger('app_id')->nullable()->index();
            $table->string('pf_hold', 16)->nullable();
        });

        $apps = [];
        $columns = Schema::getColumnListing('oauth_clients');
        $select = array_values(array_intersect(['id', 'user_id', 'name', 'redirect', 'personal_access_client', 'password_client', 'created_at'], $columns));

        DB::table('oauth_clients')->select($select)->orderBy('id')->chunkById(1000, function ($clients) use (&$apps) {
            $byApp = [];

            foreach ($clients as $client) {
                $identity = OauthAppService::identity(
                    (string) $client->name,
                    null,
                    (string) ($client->redirect ?? ''),
                    OauthAppService::isBuiltin($client),
                );

                if (! isset($apps[$identity['key']])) {
                    $apps[$identity['key']] = DB::table('oauth_apps')->insertGetId([
                        'key' => $identity['key'],
                        'name' => $identity['name'],
                        'website' => null,
                        'redirect' => $identity['redirect'],
                        'status' => 'approved',
                        'builtin' => OauthAppService::isBuiltin($client),
                        'user_id' => $client->user_id ?? null,
                        'created_at' => $client->created_at ?? now(),
                        'updated_at' => now(),
                    ]);
                }

                $byApp[$apps[$identity['key']]][] = $client->id;
            }

            foreach ($byApp as $appId => $ids) {
                DB::table('oauth_clients')->whereIn('id', $ids)->update(['app_id' => $appId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropIndex(['app_id']);
            $table->dropColumn(['app_id', 'pf_hold']);
        });

        Schema::dropIfExists('oauth_apps');
    }
};
