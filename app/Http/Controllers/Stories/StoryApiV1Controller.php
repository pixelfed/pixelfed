<?php

namespace App\Http\Controllers\Stories;

use App\Exceptions\DirectMessageException;
use App\Http\Controllers\Controller;
use App\Http\Resources\StoryView as StoryViewResource;
use App\Jobs\StoryPipeline\StoryDelete;
use App\Jobs\StoryPipeline\StoryFanout;
use App\Jobs\StoryPipeline\StoryReplyDeliver;
use App\Jobs\StoryPipeline\StoryViewDeliver;
use App\Models\DmMessage;
use App\Models\Follower;
use App\Models\Media;
use App\Models\Status;
use App\Models\Story;
use App\Models\StoryShare;
use App\Models\StoryView;
use App\Services\AccountService;
use App\Services\DirectMessageService;
use App\Services\Federation\FederationPolicy;
use App\Services\GroupStoryShareService;
use App\Services\Klipy\KlipyMedia;
use App\Services\LocalOnlyService;
use App\Services\MediaPathService;
use App\Services\StoryIndexService;
use App\Services\StoryOverlayService;
use App\Services\StoryPollService;
use App\Services\StoryService;
use App\Services\StoryShareService;
use App\Services\StoryViewService;
use App\Services\UserRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

class StoryApiV1Controller extends Controller
{
    const RECENT_KEY = 'pf:stories:recent-by-id:';

    const RECENT_TTL = 300;

    public function carousel(Request $request): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);
        $pid = $request->user()->profile_id;

        if (db_is_pgsql()) {
            $s = Cache::remember(self::RECENT_KEY.$pid, self::RECENT_TTL, function () use ($pid) {
                return Story::select('stories.*', 'followers.following_id')
                    ->leftJoin('followers', 'followers.following_id', 'stories.profile_id')
                    ->where('followers.profile_id', $pid)
                    ->where('stories.active', true)
                    ->get()
                    ->map(function ($s) {
                        $r = new \StdClass;
                        $r->id = $s->id;
                        $r->profile_id = $s->profile_id;
                        $r->type = $s->type;
                        $r->path = $s->path;

                        return $r;
                    })
                    ->unique('profile_id');
            });
        } else {
            $s = Cache::remember(self::RECENT_KEY.$pid, self::RECENT_TTL, function () use ($pid) {
                return Story::select('stories.*', 'followers.following_id')
                    ->leftJoin('followers', 'followers.following_id', 'stories.profile_id')
                    ->where('followers.profile_id', $pid)
                    ->where('stories.active', true)
                    ->orderBy('id')
                    ->get();
            });
        }

        $federates = FederationPolicy::accountGate();

        $nodes = $s->map(function ($s) use ($pid, $federates) {
            $profile = AccountService::get($s->profile_id, true);
            if (! $profile || ! isset($profile['id']) || ! $federates($profile)) {
                return false;
            }

            return [
                'id' => (string) $s->id,
                'pid' => (string) $s->profile_id,
                'type' => $s->type,
                'src' => url(Storage::url($s->path)),
                'duration' => $s->duration ?? 3,
                'seen' => StoryService::hasSeen($pid, $s->id),
                'created_at' => $s->created_at->format('c'),
            ];
        })
            ->filter()
            ->groupBy('pid')
            ->map(function ($item) use ($pid) {
                $profile = AccountService::get($item[0]['pid'], true);
                $latest = StoryService::latest($profile['id']);

                // No latest story (e.g. just expired): drop the author rather
                // than ranking them seen=false off a null/deleted id.
                if (! $latest) {
                    return null;
                }

                $url = $profile['local'] ? url("/stories/{$profile['username']}") :
                    url("/i/rs/{$profile['id']}");

                return [
                    'id' => 'pfs:'.$profile['id'],
                    'user' => [
                        'id' => (string) $profile['id'],
                        'username' => $profile['username'],
                        'username_acct' => $profile['acct'],
                        'avatar' => $profile['avatar'],
                        'local' => $profile['local'],
                        'is_author' => $profile['id'] == $pid,
                    ],
                    'nodes' => $item,
                    'url' => $url,
                    'seen' => StoryService::hasSeen($pid, $latest),
                ];
            })
            ->filter()
            ->sortBy('seen')
            ->values();

        $res = [
            'self' => [],
            'nodes' => $nodes,
        ];

        if (Story::whereProfileId($pid)->whereActive(true)->exists()) {
            $selfStories = Story::whereProfileId($pid)
                ->whereActive(true)
                ->get()
                ->map(function ($s) {
                    return [
                        'id' => (string) $s->id,
                        'type' => $s->type,
                        'src' => url(Storage::url($s->path)),
                        'duration' => $s->duration,
                        'seen' => true,
                        'created_at' => $s->created_at->format('c'),
                    ];
                })
                ->sortBy('id')
                ->values();
            $selfProfile = AccountService::get($pid, true);
            $res['self'] = [
                'user' => [
                    'id' => (string) $selfProfile['id'],
                    'username' => $selfProfile['acct'],
                    'avatar' => $selfProfile['avatar'],
                    'local' => $selfProfile['local'],
                    'is_author' => true,
                ],

                'nodes' => $selfStories,
            ];
        }

        return response()->json($res, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function selfCarousel(Request $request): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);
        $pid = $request->user()->profile_id;

        if (db_is_pgsql()) {
            $s = Cache::remember(self::RECENT_KEY.$pid, self::RECENT_TTL, function () use ($pid) {
                return Story::select('stories.*', 'followers.following_id')
                    ->leftJoin('followers', 'followers.following_id', 'stories.profile_id')
                    ->where('followers.profile_id', $pid)
                    ->where('stories.active', true)
                    ->get()
                    ->map(function ($s) {
                        $r = new \StdClass;
                        $r->id = $s->id;
                        $r->profile_id = $s->profile_id;
                        $r->type = $s->type;
                        $r->path = $s->path;

                        return $r;
                    })
                    ->unique('profile_id');
            });
        } else {
            $s = Cache::remember(self::RECENT_KEY.$pid, self::RECENT_TTL, function () use ($pid) {
                return Story::select('stories.*', 'followers.following_id')
                    ->leftJoin('followers', 'followers.following_id', 'stories.profile_id')
                    ->where('followers.profile_id', $pid)
                    ->where('stories.active', true)
                    ->orderBy('id')
                    ->get();
            });
        }

        $federates = FederationPolicy::accountGate();

        $nodes = $s->map(function ($s) use ($pid, $federates) {
            $profile = AccountService::get($s->profile_id, true);
            if (! $profile || ! isset($profile['id']) || ! $federates($profile)) {
                return false;
            }

            return [
                'id' => (string) $s->id,
                'pid' => (string) $s->profile_id,
                'type' => $s->type,
                'src' => url(Storage::url($s->path)),
                'duration' => $s->duration ?? 3,
                'seen' => StoryService::hasSeen($pid, $s->id),
                'created_at' => $s->created_at->format('c'),
            ];
        })
            ->filter()
            ->groupBy('pid')
            ->map(function ($item) use ($pid) {
                $profile = AccountService::get($item[0]['pid'], true);
                $latest = StoryService::latest($profile['id']);

                // No latest story (e.g. just expired): drop the author rather
                // than ranking them seen=false off a null/deleted id.
                if (! $latest) {
                    return null;
                }

                $url = $profile['local'] ? url("/stories/{$profile['username']}") :
                    url("/i/rs/{$profile['id']}");

                return [
                    'id' => 'pfs:'.$profile['id'],
                    'user' => [
                        'id' => (string) $profile['id'],
                        'username' => $profile['username'],
                        'username_acct' => $profile['acct'],
                        'avatar' => $profile['avatar'],
                        'local' => $profile['local'],
                        'is_author' => $profile['id'] == $pid,
                    ],
                    'nodes' => $item,
                    'url' => $url,
                    'seen' => StoryService::hasSeen($pid, $latest),
                ];
            })
            ->filter()
            ->sortBy('seen')
            ->values();

        $selfProfile = AccountService::get($pid, true);
        $res = [
            'self' => [
                'user' => [
                    'id' => (string) $selfProfile['id'],
                    'username' => $selfProfile['acct'],
                    'avatar' => $selfProfile['avatar'],
                    'local' => $selfProfile['local'],
                    'is_author' => true,
                ],

                'nodes' => [],
            ],
            'nodes' => $nodes,
        ];

        if (Story::whereProfileId($pid)->whereActive(true)->exists()) {
            $selfStories = Story::whereProfileId($pid)
                ->whereActive(true)
                ->get()
                ->map(function ($s) {
                    return [
                        'id' => (string) $s->id,
                        'type' => $s->type,
                        'src' => url(Storage::url($s->path)),
                        'duration' => $s->duration,
                        'seen' => true,
                        'created_at' => $s->created_at->format('c'),
                    ];
                })
                ->sortBy('id')
                ->values();
            $res['self']['nodes'] = $selfStories;
        }

        return response()->json($res, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function add(Request $request): array
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $this->validate($request, [
            'file' => [
                'required',
                'mimetypes:image/jpeg,image/jpg,image/png,video/mp4',
                'max:'.config_cache('pixelfed.max_photo_size'),
            ],
            'duration' => 'sometimes|integer|min:0|max:30',
        ]);

        $user = $request->user();

        if (StoryService::reachedDailyLimit((int) $user->profile_id)) {
            abort(418, 'You have reached your limit for new Stories today.');
        }

        $photo = $request->file('file');

        if (Str::endsWith((string) $photo->getMimeType(), 'mp4') && StoryService::videoTooLong($photo)) {
            abort(422, 'Story videos can be up to '.StoryService::maxVideoSeconds().' seconds long.');
        }

        $path = $this->storeMedia($photo, $user);

        $story = new Story;
        $story->duration = $request->integer('duration', 3);
        $story->profile_id = $user->profile_id;
        $story->type = Str::endsWith($photo->getMimeType(), 'mp4') ? 'video' : 'photo';
        $story->mime = $photo->getMimeType();
        $story->path = $path;
        $story->local = true;
        $story->size = $photo->getSize();
        $story->bearcap_token = Str::random(64);
        $story->expires_at = now()->addMinutes(1440);
        $story->save();

        $url = $story->path;

        $res = [
            'code' => 200,
            'msg' => 'Successfully added',
            'media_id' => (string) $story->id,
            'media_url' => url(Storage::url($url)).'?v='.time(),
            'media_type' => $story->type,
        ];

        return $res;
    }

    public function publish(Request $request): array
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $this->validate($request, [
            'media_id' => 'required',
            'duration' => 'required|integer|min:0|max:30',
            'can_reply' => 'required|boolean',
            'can_react' => 'required|boolean',
        ]);

        $id = $request->input('media_id');
        $user = $request->user();
        $story = Story::whereProfileId($user->profile_id)
            ->findOrFail($id);

        $story->active = true;
        $story->duration = $request->input('duration', 10);
        $story->can_reply = $request->input('can_reply');
        $story->can_react = $request->input('can_react');
        $story->save();

        $index = app(StoryIndexService::class);
        $index->indexStory($story);

        StoryService::delLatest($story->profile_id);
        StoryFanout::dispatch($story)->onQueue('story');
        StoryService::addRotateQueue($story->id);

        return [
            'code' => 200,
            'msg' => 'Successfully published',
        ];
    }

    public function carouselNext(Request $request): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);
        $pid = (int) $request->user()->profile_id;

        $index = app(StoryIndexService::class);

        $federates = FederationPolicy::accountGate();

        $profileHydrator = function (array $ids) use ($federates) {
            $out = [];
            foreach ($ids as $id) {
                $p = AccountService::get($id, true);
                if ($p && isset($p['id']) && $federates($p)) {
                    $out[(int) $p['id']] = $p;
                }
            }

            return $out;
        };

        $nodes = $index->fetchCarouselNodes($pid, $profileHydrator);

        return response()->json(
            [
                'nodes' => array_values($nodes),
            ],
            200,
            [],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );
    }

    public function publishNext(Request $request): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $validated = $this->validate($request, [
            'image' => [
                'required',
                'image',
                'mimes:jpeg,jpg,png',
                File::image()
                    ->min(10)
                    ->max(((int) config_cache('pixelfed.max_photo_size')) ?: (6 * 1024))
                    ->dimensions(Rule::dimensions()->width(1080)->height(1920)),
            ],
            'overlays' => 'nullable|array|min:0|max:4',
            'can_reply' => 'sometimes|boolean',
            'can_react' => 'sometimes|boolean',
            'overlays.*.absoluteScale' => 'numeric|min:0.1|max:5',
            'overlays.*.absoluteX' => 'numeric',
            'overlays.*.absoluteY' => 'numeric',
            'overlays.*.color' => 'hex_color',
            'overlays.*.backgroundColor' => ['string', 'regex:'.StoryOverlayService::BACKGROUND_PATTERN],
            'overlays.*.content' => 'string|min:1|max:250',
            'overlays.*.fontSize' => 'numeric|min:10|max:180',
            'overlays.*.fontFamily' => 'string|in:default,serif,mono,rounded,bold',
            'overlays.*.height' => 'nullable|numeric|min:0|max:2',
            'overlays.*.rotation' => 'numeric|min:-360|max:360',
            'overlays.*.scale' => 'numeric|min:0.1|max:5',
            'overlays.*.x' => 'numeric',
            'overlays.*.y' => 'numeric',
            'overlays.*.type' => 'string|in:text,mention,url,hashtag',
            'overlays.*.width' => 'nullable|numeric|min:0|max:2',
            'post_id' => 'sometimes|nullable|integer|min:1',
            'group_post_id' => 'sometimes|nullable|integer|min:1',
            'post_x' => 'required_with:post_id,group_post_id|numeric|min:0|max:1',
            'post_y' => 'required_with:post_id,group_post_id|numeric|min:0|max:1',
            'post_w' => 'required_with:post_id,group_post_id|numeric|min:0.05|max:1',
            'post_h' => 'required_with:post_id,group_post_id|numeric|min:0.05|max:1',
            'poll' => 'sometimes|nullable|array',
            'poll.question' => 'required_with:poll|string|min:1|max:'.StoryPollService::MAX_QUESTION,
            'poll.options' => 'required_with:poll|array|min:'.StoryPollService::MIN_OPTIONS.'|max:'.StoryPollService::MAX_OPTIONS,
            'poll.options.*' => 'required|string|min:1|max:'.StoryPollService::MAX_OPTION.'|distinct:ignore_case',
            'poll.x' => 'required_with:poll|numeric|min:0|max:1',
            'poll.y' => 'required_with:poll|numeric|min:0|max:1',
            'poll.w' => 'required_with:poll|numeric|min:0.05|max:1',
            'poll.h' => 'required_with:poll|numeric|min:0.02|max:1',
            'poll.rotation' => 'nullable|numeric|min:-180|max:180',
        ]);

        $user = $request->user();
        $pid = $user->profile_id;

        abort_if(UserRoleService::denies($user, 'can-use-stories'), 403, 'Invalid permissions for this action');

        abort_if(! empty($validated['post_id']) && ! empty($validated['group_post_id']), 422, 'Add one post at a time.');

        $shared = ! empty($validated['post_id']) ? StoryShareService::shareable($user->profile, $validated['post_id']) : null;
        $sharedGroup = ! empty($validated['group_post_id']) ? GroupStoryShareService::shareable($user->profile, $validated['group_post_id']) : null;
        $box = $shared || $sharedGroup ? [
            'x' => round((float) $validated['post_x'], 4),
            'y' => round((float) $validated['post_y'], 4),
            'w' => round((float) $validated['post_w'], 4),
            'h' => round((float) $validated['post_h'], 4),
        ] : null;

        if (StoryService::reachedDailyLimit((int) $user->profile_id)) {
            return response()->json([
                'code' => 418,
                'error' => 'You’ve reached your daily limit of '.StoryService::maxPerDay().' Stories.',
            ], 418, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }

        DB::beginTransaction();

        try {
            $photo = $validated['image'];
            $path = $this->storeMedia($photo, $user);

            $allowedOverlayFields = [
                'absoluteScale',
                'absoluteX',
                'absoluteY',
                'backgroundColor',
                'color',
                'content',
                'fontFamily',
                'fontSize',
                'height',
                'rotation',
                'scale',
                'width',
                'x',
                'y',
                'type',
            ];

            $filteredOverlays = [];
            if (isset($validated['overlays'])) {
                foreach ($validated['overlays'] as $index => $overlay) {
                    $filteredOverlay = Arr::only($overlay, $allowedOverlayFields);

                    if (isset($filteredOverlay['type']) && isset($filteredOverlay['content'])) {
                        $content = $filteredOverlay['content'];
                        $type = $filteredOverlay['type'];

                        switch ($type) {
                            case 'text':
                                if (! preg_match('/^[a-zA-Z0-9\s\p{P}\p{S}]*$/u', $content)) {
                                    throw ValidationException::withMessages([
                                        "overlays.{$index}.content" => 'Text overlays contain unsupported characters.',
                                    ]);
                                }
                                break;

                            case 'hashtag':
                                if (! preg_match('/^#[A-Za-z0-9_]{1,29}$/', $content)) {
                                    throw ValidationException::withMessages([
                                        "overlays.{$index}.content" => 'Invalid hashtag overlay.',
                                    ]);
                                }
                                break;

                            case 'mention':
                                $username = ltrim($content, '@');

                                $doesFollow = DB::table('followers as f')
                                    ->where('f.following_id', $pid)
                                    ->whereExists(function ($q) use ($username) {
                                        $q->select(DB::raw(1))
                                            ->from('profiles as p')
                                            ->whereColumn('p.id', 'f.profile_id')
                                            ->where('p.username', $username);
                                    })
                                    ->exists();

                                if (! $doesFollow) {
                                    throw ValidationException::withMessages([
                                        "overlays.{$index}.content" => 'The mentioned user does not exist.',
                                    ]);
                                }

                                $filteredOverlay['content'] = $username;
                                break;

                            case 'url':
                                if (! filter_var($content, FILTER_VALIDATE_URL)) {
                                    throw ValidationException::withMessages([
                                        "overlays.{$index}.content" => 'Invalid URL format.',
                                    ]);
                                }

                                $parsedUrl = parse_url($content);
                                if (! in_array($parsedUrl['scheme'] ?? '', ['https'])) {
                                    throw ValidationException::withMessages([
                                        "overlays.{$index}.content" => 'Only HTTPS URLs are allowed.',
                                    ]);
                                }

                                $linkFollowers = StoryService::linkMinFollowers();
                                if ((int) $user->profile->followers_count < $linkFollowers) {
                                    throw ValidationException::withMessages([
                                        "overlays.{$index}.content" => 'Link stickers unlock at '.number_format($linkFollowers).' followers.',
                                    ]);
                                }
                                break;

                            default:
                                throw ValidationException::withMessages([
                                    "overlays.{$index}.type" => 'Invalid overlay type.',
                                ]);
                        }
                    }

                    $filteredOverlays[] = $filteredOverlay;
                }
            }

            $poll = StoryPollService::fromInput($validated['poll'] ?? null);
            if ($poll) {
                foreach (['question' => $poll['question'], ...$poll['options']] as $key => $value) {
                    if ($value === '' || ! preg_match('/^[a-zA-Z0-9\s\p{P}\p{S}]*$/u', $value)) {
                        throw ValidationException::withMessages([
                            ($key === 'question' ? 'poll.question' : "poll.options.{$key}") => 'Polls can use letters A to Z, numbers, punctuation and emoji.',
                        ]);
                    }
                }
            }

            $story = new Story;
            $story->duration = 7;
            $story->profile_id = $user->profile_id;
            $story->type = 'photo';
            $story->mime = $photo->getMimeType();
            $story->path = $path;
            $story->local = true;
            $story->size = $photo->getSize();
            $story->bearcap_token = Str::random(64);
            $story->expires_at = now()->addDay();
            $story->active = true;
            $story->story = $poll ? ['overlays' => $filteredOverlays, 'poll' => $poll] : ['overlays' => $filteredOverlays];
            $story->can_reply = $request->boolean('can_reply', true);
            $story->can_react = $request->boolean('can_react', true);

            if ($shared) {
                StoryShareService::attach($story, $shared['status'], $shared['author'], $box);
                $story->local_only = LocalOnlyService::inherited($shared['status']);
            }

            if ($sharedGroup) {
                GroupStoryShareService::attach($story, $sharedGroup['post'], $sharedGroup['group'], $sharedGroup['author'], $box);
            }

            $story->save();

            if ($shared) {
                StoryShareService::record($story, $shared['status'], $user->profile);
            }

            if ($sharedGroup) {
                GroupStoryShareService::record($story, $sharedGroup['post'], $user->profile);
            }

            StoryService::delLatest($story->profile_id);
            StoryFanout::dispatch($story)->onQueue('story');
            StoryService::addRotateQueue($story->id);

            DB::commit();

            $index = app(StoryIndexService::class);
            $index->indexStory($story);

            $res = [
                'code' => 200,
                'msg' => 'Successfully added',
            ];

            return response()->json($res);
        } catch (ValidationException $e) {
            DB::rollback();

            throw $e;
        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Story creation failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            $res = [
                'code' => 500,
                'msg' => 'Failed to create story',
            ];

            return response()->json($res, 500);
        }
    }

    public function mentionAutocomplete(Request $request): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $data = $request->validate([
            'q' => ['required', 'string', 'max:120'],
        ]);

        $pid = $request->user()->profile_id;

        $q = str_starts_with($data['q'], '@') ? substr($data['q'], 1) : $data['q'];

        $rows = DB::table('profiles as p')
            ->select('p.id', 'p.username')
            ->where('p.username', 'like', $q.'%')
            ->whereExists(function ($sub) use ($pid) {
                $sub->select(DB::raw(1))
                    ->from('followers as f')
                    ->whereColumn('f.profile_id', 'p.id')
                    ->where('f.following_id', $pid);
            })
            ->orderBy('p.username')
            ->limit(10)
            ->get()
            ->map(function ($item) {
                if ($item && $item->id) {
                    return AccountService::get($item->id, true);
                }
            })
            ->filter()
            ->values();

        return response()->json($rows);
    }

    public function delete(Request $request, $id): array
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $user = $request->user();

        $story = Story::whereProfileId($user->profile_id)
            ->findOrFail($id);
        $story->active = false;
        $story->save();

        $index = app(StoryIndexService::class);
        $index->removeStory($id, $story->profile_id);

        StoryDelete::dispatch($story)->onQueue('story');

        return [
            'code' => 200,
            'msg' => 'Successfully deleted',
        ];
    }

    public function viewed(Request $request): array
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $this->validate($request, [
            'id' => 'required|min:1',
        ]);
        $id = $request->input('id');
        $pid = $request->user()->profile_id;
        $authed = $request->user()->profile;

        $story = Story::whereActive(true)->findOrFail($id);

        $profile = $story->profile;

        if ($story->profile_id == $pid) {
            return [];
        }

        $following = Follower::whereProfileId($pid)->whereFollowingId($story->profile_id)->exists();
        abort_if(! $following, 403, 'Invalid permission');

        $recorded = app(StoryViewService::class)->record($story, (int) $pid);

        if ($recorded && $story->local == false) {
            StoryViewDeliver::dispatch($story, $authed)->onQueue('story');
        }

        Cache::forget(self::RECENT_KEY.$pid);

        return ['code' => 200];
    }

    public function comment(Request $request): array
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);
        $this->validate($request, [
            'sid' => 'required',
            'caption' => 'required|string',
        ]);

        $this->sendReply($request, $request->input('sid'), strip_tags($request->input('caption')));

        return [
            'code' => 200,
            'msg' => 'Sent!',
        ];
    }

    public function shareCard(Request $request, $id): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);
        abort_if(UserRoleService::denies($request->user(), 'can-use-stories'), 403, 'Invalid permissions for this action');

        return response()->json(StoryShareService::card($request->user()->profile, $id));
    }

    public function shareGroupCard(Request $request, $id): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);
        abort_if(UserRoleService::denies($request->user(), 'can-use-stories'), 403, 'Invalid permissions for this action');

        return response()->json(GroupStoryShareService::card($request->user()->profile, $id));
    }

    public function shareGroupImage(Request $request, $id)
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $image = GroupStoryShareService::image($request->user()->profile, $id, $request->input('part') === 'avatar' ? 'avatar' : 'photo');
        abort_if(! $image, 404, 'This image could not be loaded.');

        return response($image['bytes'], 200, [
            'Content-Type' => $image['mime'],
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sharedStory(Request $request, $id): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);
        $pid = (int) $request->user()->profile_id;

        $share = StoryShare::query()->find($id);
        $story = $share ? Story::query()->whereKey($share->story_id)->where('active', true)->first() : null;
        abort_if(! $share || ! $story || now()->gt($story->expires_at), 404, 'This story has expired.');

        $follows = Follower::whereProfileId($pid)->whereFollowingId($story->profile_id)->exists();
        abort_unless($share->status_profile_id === $pid || $follows || (int) $story->profile_id === $pid, 403, 'This story is not available.');
        abort_if(in_array($pid, array_map('intval', $story->profile->blockedIds()->toArray()), true), 403, 'This story is not available.');

        $profile = AccountService::get((int) $story->profile_id, true);
        abort_if(! $profile, 404, 'This story has expired.');

        $data = is_array($story->story) ? $story->story : [];

        return response()->json([
            'id' => 'pfs:'.$profile['id'],
            'username' => $profile['username'],
            'username_acct' => $profile['acct'],
            'profile_id' => (string) $profile['id'],
            'avatar' => $profile['avatar'],
            'is_author' => (int) $story->profile_id === $pid,
            'stories' => [[
                'id' => (string) $story->id,
                'type' => $story->type,
                'url' => url(Storage::url($story->path)),
                'overlays' => is_array($data['overlays'] ?? null) ? $data['overlays'] : [],
                'duration' => max(((int) $story->duration) * 1000, 10000),
                'viewed' => false,
                'can_reply' => $follows && (bool) $story->can_reply && StoryService::repliesEnabled(),
                'post' => StoryShareService::carouselPost($data['post'] ?? null),
                'created_at' => $story->created_at?->toIso8601String(),
            ]],
            'url' => ! empty($profile['local']) ? url('/stories/'.$profile['username']) : url('/i/rs/'.$profile['id']),
            'hasViewed' => false,
        ]);
    }

    public function shareImage(Request $request, $id)
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $image = StoryShareService::image($request->user()->profile, $id, $request->input('part') === 'avatar' ? 'avatar' : 'photo');
        abort_if(! $image, 404, 'This image could not be loaded.');

        return response($image['bytes'], 200, [
            'Content-Type' => $image['mime'],
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reply(Request $request, $id): JsonResponse
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);
        $this->validate($request, [
            'text' => 'required_without:media_id|nullable|string|max:'.(int) config('dm.max_message_length'),
            'media_id' => 'sometimes|nullable|integer|min:1',
        ]);

        $text = trim(strip_tags((string) $request->input('text', '')));
        $media = $request->filled('media_id') ? $this->replyMedia($request) : null;
        abort_if($text === '' && $media === null, 422, 'Write a reply first.');

        $message = $this->sendReply($request, $id, $text, $media);

        return response()->json([
            'id' => (string) $message->id,
            'conversation_id' => (string) $message->conversation_id,
        ]);
    }

    /**
     * @return Collection<int, Media>
     */
    protected function replyMedia(Request $request): Collection
    {
        try {
            $media = app(DirectMessageService::class)->attachableMedia($request->user(), [(int) $request->input('media_id')]);
        } catch (DirectMessageException $e) {
            abort(422, $e->getMessage());
        }

        abort_unless($media->every(fn (Media $item) => KlipyMedia::is($item)), 422, 'Only GIFs can be sent as a story reply.');

        return $media;
    }

    /**
     * @param  Collection<int, Media>|null  $media
     */
    protected function sendReply(Request $request, $storyId, string $text, ?Collection $media = null): DmMessage
    {
        $user = $request->user();
        $pid = $user->profile_id;
        abort_if(UserRoleService::denies($user, 'can-use-stories'), 403, 'Invalid permissions for this action');

        $story = Story::whereActive(true)->find($storyId);
        abort_if(! $story || now()->gt($story->expires_at), 404, 'This story has expired.');
        abort_if((int) $story->profile_id === (int) $pid, 422, 'You cannot reply to your own story.');

        $following = Follower::whereProfileId($pid)->whereFollowingId($story->profile_id)->exists();
        abort_if(! $following, 403, 'Only people who follow '.$story->profile->username.' can reply.');
        abort_if(in_array($pid, $story->profile->blockedIds()->toArray()), 403, 'You cannot reply to this story.');
        abort_if(! StoryService::repliesEnabled(), 422, 'Replies to stories are turned off on this server.');
        abort_if(! $story->can_reply, 422, $story->profile->username.' turned off replies for this story.');

        $status = new Status;
        $status->type = 'story:reply';
        $status->profile_id = $pid;
        $status->caption = $text;
        $status->rendered = '';
        $status->scope = 'direct';
        $status->visibility = 'direct';
        $status->in_reply_to_profile_id = $story->profile_id;
        $status->entities = json_encode([
            'story_id' => $story->id,
        ]);
        $status->save();

        // Shows up in the conversation with the story author, who is
        // notified when they are on this server
        $message = app(DirectMessageService::class)->storeStoryMessage(
            $user->profile,
            $story->profile,
            DmMessage::TYPE_STORY_COMMENT,
            $text,
            [
                'story_username' => $story->profile->username,
                'story_actor_username' => $user->username,
                'story_id' => $story->id,
                'story_profile_id' => (string) $story->profile_id,
                'story_media_url' => url(Storage::url($story->path)),
                'story_type' => $story->type,
                'story_expires_at' => $story->expires_at?->toAtomString(),
                'caption' => $text,
            ],
            $status->id,
            null,
            $media
        );

        if (! $story->local) {
            StoryReplyDeliver::dispatch($story, $status)->onQueue('story');
        }

        return $message;
    }

    protected function storeMedia($photo, $user)
    {
        $mimes = explode(',', config_cache('pixelfed.media_types'));
        if (in_array($photo->getMimeType(), [
            'image/jpeg',
            'image/png',
            'video/mp4',
        ]) === false) {
            abort(400, 'Invalid media type');
        }

        $storagePath = MediaPathService::story($user->profile);
        $path = $photo->storePubliclyAs($storagePath, Str::random(random_int(2, 12)).'_'.Str::random(random_int(32, 35)).'_'.Str::random(random_int(1, 14)).'.'.$photo->extension());

        return $path;
    }

    public function viewers(Request $request)
    {
        abort_if(! (bool) config_cache('instance.stories.enabled') || ! $request->user(), 404);

        $this->validate($request, [
            'sid' => 'required|string|min:1|max:50',
        ]);

        $pid = $request->user()->profile_id;
        $sid = $request->input('sid');

        $story = Story::whereProfileId($pid)
            ->whereActive(true)
            ->findOrFail($sid);

        $viewers = StoryView::whereStoryId($story->id)
            ->orderByDesc('id')
            ->cursorPaginate(10)
            ->withQueryString();

        return StoryViewResource::collection($viewers);
    }
}
