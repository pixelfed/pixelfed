<?php

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Models\UserFilter;
use App\Services\AccountService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();
});

function sv12User(array $attrs = [], array $profile = []): User
{
    $user = User::factory()->create($attrs);
    $user->refresh();

    if ($profile) {
        $user->profile->update($profile);
        $user->refresh();
        AccountService::del($user->profile_id);
    }

    return $user;
}

function sv12Post(User $user, array $attrs = []): Status
{
    $status = Status::factory()->create([
        'profile_id' => $user->profile_id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
        ...$attrs,
    ]);

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $user->profile_id,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v2/'.$user->profile_id.'/'.$status->id.'.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

function sv12Collection(User $user, string $title, array $attrs = [], int $posts = 1): Collection
{
    $collection = new Collection;
    $collection->profile_id = $user->profile_id;
    $collection->title = $title;
    $collection->description = $attrs['description'] ?? null;
    $collection->visibility = $attrs['visibility'] ?? 'public';
    $collection->sort = 'oldest';
    $collection->published_at = array_key_exists('published_at', $attrs) ? $attrs['published_at'] : now();
    $collection->save();

    for ($i = 0; $i < $posts; $i++) {
        CollectionItem::create([
            'collection_id' => $collection->id,
            'object_type' => Status::class,
            'object_id' => sv12Post($user)->id,
            'order' => $i,
        ]);
    }

    return $collection->fresh();
}

function sv12Block(User $by, User $target): void
{
    UserFilter::create([
        'user_id' => $by->profile_id,
        'filterable_id' => $target->profile_id,
        'filterable_type' => Profile::class,
        'filter_type' => 'block',
    ]);
    Redis::flushdb();
}

function sv12Titles(array $collections): array
{
    return collect($collections)->pluck('title')->all();
}

describe('GET /api/v1.2/search', function () {
    it('requires authentication', function () {
        $this->getJson('/api/v1.2/search?q=film')->assertUnauthorized();
    });

    it('requires a query', function () {
        Passport::actingAs(sv12User(), ['read']);

        $this->getJson('/api/v1.2/search?q=')->assertStatus(422);
        $this->getJson('/api/v1.2/search?q=film&type=places')->assertStatus(422);
    });

    it('returns every result type, collections included', function () {
        Passport::actingAs(sv12User(), ['read']);

        $this->getJson('/api/v1.2/search?q=film')
            ->assertOk()
            ->assertJsonStructure(['accounts', 'hashtags', 'statuses', 'collections', 'groups'])
            ->assertJsonPath('open', null);
    });

    it('finds public collections by title, title matches first', function () {
        $owner = sv12User();
        sv12Collection($owner, 'Winter coast', ['description' => 'Shot on film in January']);
        sv12Collection($owner, 'Expired film');
        sv12Collection($owner, 'Film scans');
        sv12Collection($owner, 'Harbour mornings');

        Passport::actingAs(sv12User(), ['read']);

        $res = $this->getJson('/api/v1.2/search?q=film&type=collections')->assertOk();

        expect(sv12Titles($res->json('collections')))->toBe(['Film scans', 'Expired film', 'Winter coast'])
            ->and($res->json('accounts'))->toBe([])
            ->and($res->json('collections.0.previews'))->toHaveCount(1)
            ->and($res->json('collections.0.account.id'))->toBe((string) $owner->profile_id);
    });

    it('sends up to four previews for each collection', function () {
        $owner = sv12User();
        sv12Collection($owner, 'Film scans', [], 6);

        Passport::actingAs(sv12User(), ['read']);

        expect($this->getJson('/api/v1.2/search?q=film&type=collections')->json('collections.0.previews'))->toHaveCount(4);
    });

    it('leaves out collections that are not public', function () {
        $owner = sv12User();
        sv12Collection($owner, 'Film private', ['visibility' => 'private']);
        sv12Collection($owner, 'Film draft', ['visibility' => 'draft', 'published_at' => null]);
        sv12Collection($owner, 'Film unpublished', ['published_at' => null]);
        sv12Collection($owner, 'Film empty', [], 0);
        sv12Collection(sv12User([], ['is_private' => true]), 'Film locked');
        sv12Collection(sv12User([], ['status' => 'suspended']), 'Film suspended');
        sv12Collection($owner, 'Film public');

        Passport::actingAs(sv12User(), ['read']);

        expect(sv12Titles($this->getJson('/api/v1.2/search?q=film&type=collections')->json('collections')))->toBe(['Film public']);
    });

    it('leaves out collections from blocked accounts either way', function () {
        $viewer = sv12User();
        $blocked = sv12User();
        $blocker = sv12User();
        sv12Collection($blocked, 'Film blocked');
        sv12Collection($blocker, 'Film blocker');
        sv12Collection(sv12User(), 'Film fine');

        sv12Block($viewer, $blocked);
        sv12Block($blocker, $viewer);

        Passport::actingAs($viewer, ['read']);

        expect(sv12Titles($this->getJson('/api/v1.2/search?q=film&type=collections')->json('collections')))->toBe(['Film fine']);
    });

    it('treats wildcards as plain text', function () {
        $owner = sv12User();
        sv12Collection($owner, 'Film scans');
        sv12Collection($owner, '100% film');

        Passport::actingAs(sv12User(), ['read']);

        expect(sv12Titles($this->getJson('/api/v1.2/search?q='.urlencode('%').'&type=collections')->json('collections')))->toBe(['100% film'])
            ->and($this->getJson('/api/v1.2/search?q=_&type=collections')->json('collections'))->toBe([]);
    });

    it('skips collections for handles and other type filters', function () {
        sv12Collection(sv12User(), 'Film scans');

        Passport::actingAs(sv12User(), ['read']);

        expect($this->getJson('/api/v1.2/search?q=film&type=accounts')->json('collections'))->toBe([])
            ->and($this->getJson('/api/v1.2/search?q=@film')->json('collections'))->toBe([]);
    });

    it('opens a pasted link to a local collection', function () {
        $owner = sv12User();
        $collection = sv12Collection($owner, 'Ring road', [], 2);

        Passport::actingAs(sv12User(), ['read']);

        $res = $this->getJson('/api/v1.2/search?resolve=true&q='.urlencode(url('/c/'.$collection->id)))->assertOk();

        expect(sv12Titles($res->json('collections')))->toBe(['Ring road'])
            ->and($res->json('accounts'))->toBe([])
            ->and($res->json('statuses'))->toBe([])
            ->and($res->json('collections.0.previews'))->toHaveCount(2);
    });

    it('does not open a pasted link the viewer cannot see', function () {
        $owner = sv12User();
        $collection = sv12Collection($owner, 'Ring road', ['visibility' => 'private']);

        Passport::actingAs(sv12User(), ['read']);

        expect($this->getJson('/api/v1.2/search?resolve=true&q='.urlencode(url('/c/'.$collection->id)))->json('collections'))->toBe([]);
    });

    it('keeps the Mastodon search unchanged', function () {
        sv12Collection(sv12User(), 'Film scans');

        Passport::actingAs(sv12User(), ['read']);

        $this->getJson('/api/v2/search?q=film')
            ->assertOk()
            ->assertJsonMissingPath('collections');
    });
});
