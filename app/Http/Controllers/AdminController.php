<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\AdminAutospamController;
use App\Http\Controllers\Admin\AdminDirectoryController;
use App\Http\Controllers\Admin\AdminDiscoverController;
use App\Http\Controllers\Admin\AdminHashtagsController;
use App\Http\Controllers\Admin\AdminInstanceController;
use App\Http\Controllers\Admin\AdminMediaController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Resources\AdminProfile;
use App\Jobs\AdminPipeline\AdminProfileActionPipeline;
use App\Mail\AdminMessageResponse;
use App\Models\Contact;
use App\Models\CustomEmoji;
use App\Models\Instance;
use App\Models\Newsroom;
use App\Models\OauthClient;
use App\Models\Profile;
use App\Models\Status;
use App\Models\Story;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AdminStatsService;
use App\Services\ConfigCacheService;
use App\Services\IpDataService;
use App\Services\StatusService;
use App\Services\StoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    use AdminAutospamController,
        AdminDirectoryController,
        AdminDiscoverController,
        AdminHashtagsController,
        AdminInstanceController,
        // AdminGroupsController,
        AdminMediaController,
        AdminReportController,
        AdminSettingsController,
        // AdminStorageController,
        AdminUserController;

    public function __construct()
    {
        $this->middleware('admin');
    }

    public function home(): View
    {
        return view('admin.home', ['ipData' => IpDataService::datasets()]);
    }

    public function customCss(): View
    {
        return view('admin.settings.customcss');
    }

    public function saveCustomCss(Request $request): View
    {
        $this->validate($request, [
            'css' => 'sometimes|max:5000',
            'show' => 'sometimes',
        ]);
        ConfigCacheService::put('uikit.custom.css', $request->input('css'));
        ConfigCacheService::put('uikit.show_custom.css', $request->boolean('show'));

        return view('admin.settings.customcss');
    }

    public function stats(): View
    {
        $data = AdminStatsService::get();

        return view('admin.stats', ['data' => $data]);
    }

    public function getStats()
    {
        return AdminStatsService::summary();
    }

    public function getAccounts(): array
    {
        $users = User::orderByDesc('id')->cursorPaginate(10);
        $networks = IpDataService::lookupMany(collect($users->items())->pluck('app_register_ip')->filter()->all());

        $res = [
            'next_page_url' => $users->nextPageUrl(),
            'data' => $users->map(function ($user) use ($networks) {
                $account = AccountService::get($user->profile_id, true);
                if (! $account) {
                    return [
                        'id' => $user->profile_id,
                        'username' => $user->username,
                        'status' => 'deleted',
                        'avatar' => '/storage/avatars/default.jpg',
                        'created_at' => $user->created_at,
                    ];
                }
                $account['user_id'] = $user->id;
                $account['signup_network'] = ($user->app_register_ip ? ($networks[$user->app_register_ip] ?? null) : null)
                    ?? IpDataService::fromStamp($user->signup_country, $user->signup_asn !== null ? (int) $user->signup_asn : null, $user->app_register_ip);

                return $account;
            })
                ->filter(function ($user) {
                    return $user;
                }),
        ];

        return $res;
    }

    public function getPosts(): array
    {
        $posts = DB::table('statuses')
            ->orderByDesc('id')
            ->cursorPaginate(10);

        $res = [
            'next_page_url' => $posts->nextPageUrl(),
            'data' => $posts->map(function ($post) {
                $status = StatusService::get($post->id, false);
                if (! $status) {
                    return ['id' => $post->id, 'created_at' => $post->created_at];
                }

                return $status;
            }),
        ];

        return $res;
    }

    public function getInstances()
    {
        return Instance::orderByDesc('id')->cursorPaginate(10);
    }

    public function statuses(Request $request): View
    {
        $statuses = Status::orderBy('id', 'desc')->cursorPaginate(10);
        $data = $statuses->map(function ($status) {
            return StatusService::get($status->id, false);
        })
            ->filter(function ($s) {
                return $s;
            })
            ->toArray();

        return view('admin.statuses.home', ['statuses' => $statuses, 'data' => $data]);
    }

    public function showStatus(Request $request, $id): View
    {
        $status = Status::findOrFail($id);

        return view('admin.statuses.show', ['status' => $status]);
    }

    public function profiles(Request $request): View
    {
        $this->validate($request, [
            'search' => 'nullable|string|max:250',
            'filter' => [
                'nullable',
                'string',
                Rule::in(['all', 'local', 'remote']),
            ],
        ]);
        $search = $request->input('search');
        $filter = $request->input('filter');
        $limit = 12;
        $profiles = Profile::select('id', 'username')
            ->whereNull('status')
            ->when($search, function ($q, $search) {
                return $q->where('username', 'like', "%$search%");
            })->when($filter, function ($q, $filter) {
                if ($filter == 'local') {
                    return $q->whereNull('domain');
                }
                if ($filter == 'remote') {
                    return $q->whereNotNull('domain');
                }

                return $q;
            })->orderByDesc('id')
            ->simplePaginate($limit);

        return view('admin.profiles.home', ['profiles' => $profiles]);
    }

    public function profileShow(Request $request, $id): View
    {
        $profile = Profile::findOrFail($id);
        $user = $profile->user;

        return view('admin.profiles.edit', ['profile' => $profile, 'user' => $user]);
    }

    public function appsHome(Request $request): View
    {
        $filter = $request->input('filter');
        if ($filter == 'revoked') {
            $apps = OauthClient::with('user')
                ->whereNotNull('user_id')
                ->whereRevoked(true)
                ->orderByDesc('id')
                ->paginate(10);
        } else {
            $apps = OauthClient::with('user')
                ->whereNotNull('user_id')
                ->orderByDesc('id')
                ->paginate(10);
        }

        return view('admin.apps.home', ['apps' => $apps]);
    }

    public function messagesHome(Request $request): View
    {
        $this->validate($request, [
            'sort' => 'sometimes|string|in:all,open,closed',
        ]);
        $sort = $request->input('sort', 'open');

        $messages = Contact::when($sort, function ($query, $sort): void {
            if ($sort === 'open') {
                $query->whereNull('read_at');
            }
            if ($sort === 'closed') {
                $query->whereNotNull('read_at');
            }
        })
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.messages.home', ['messages' => $messages, 'sort' => $sort]);
    }

    public function messagesShow(Request $request, $id): RedirectResponse|View
    {
        $message = Contact::findOrFail($id);
        $user = User::whereNull('status')->find($message->user_id);
        if (! $user) {
            $message->read_at = now();
            $message->save();

            return redirect('/i/admin/messages/home')->with('status', 'Redirected from message sent from a deleted account');
        }

        return view('admin.messages.show', ['message' => $message]);
    }

    public function messagesReply(Request $request, $id): RedirectResponse
    {
        $this->validate($request, [
            'message' => 'required|string|min:1|max:500',
        ]);

        // if(config('mail.default') === 'log') {
        //     return redirect('/i/admin/messages/home')->with('error', 'Mail driver not configured, please setup before you can sent email.');
        // }

        $message = Contact::whereNull('responded_at')->findOrFail($id);
        $user = User::whereNull('status')->find($message->user_id);
        if (! $user) {
            $message->read_at = now();
            $message->save();

            return redirect('/i/admin/messages/home')->with('status', 'Redirected from message sent from a deleted account');
        }
        $message->response = $request->input('message');
        $message->read_at = now();
        $message->responded_at = now();
        $message->save();

        Mail::to($message->user->email)->send(new AdminMessageResponse($message));

        return redirect('/i/admin/messages/home')->with('status', 'Sent response to '.$message->user->username);
    }

    public function messagesReplyPreview(Request $request, $id)
    {
        $this->validate($request, [
            'message' => 'required|string|min:1|max:500',
        ]);

        // if(config('mail.default') === 'log') {
        //     return redirect('/i/admin/messages/home')->with('error', 'Mail driver not configured, please setup before you can sent email.');
        // }

        $message = Contact::whereNull('read_at')->findOrFail($id);
        $user = User::whereNull('status')->find($message->user_id);
        if (! $user) {
            $message->read_at = now();
            $message->save();

            return redirect('/i/admin/messages/home')->with('error', 'Redirected from message sent from a deleted account');
        }

        return new AdminMessageResponse($message);
    }

    public function messagesMarkRead(Request $request)
    {
        $this->validate($request, [
            'id' => 'required|integer|min:1',
        ]);
        $id = $request->input('id');
        $message = Contact::findOrFail($id);

        $user = User::whereNull('status')->find($message->user_id);
        if (! $user) {
            $message->read_at = now();
            $message->save();

            return redirect('/i/admin/messages/home')->with('error', 'Redirected from message sent from a deleted account');
        }
        if ($message->read_at) {
            return;
        }
        $message->read_at = now();
        $message->save();
        $request->session()->flash('status', 'Marked response from '.$message->user->username.' as read!');

        return ['status' => 200];
    }

    public function newsroomHome(Request $request): View
    {
        $newsroom = Newsroom::latest()->paginate(10);

        return view('admin.newsroom.home', ['newsroom' => $newsroom]);
    }

    public function newsroomCreate(Request $request): View
    {
        return view('admin.newsroom.create');
    }

    public function newsroomEdit(Request $request, $id): View
    {
        $news = Newsroom::findOrFail($id);

        return view('admin.newsroom.edit', ['news' => $news]);
    }

    public function newsroomDelete(Request $request, $id): RedirectResponse
    {
        $news = Newsroom::findOrFail($id);
        $news->delete();

        return redirect('/i/admin/newsroom');
    }

    public function newsroomUpdate(Request $request, $id): RedirectResponse
    {
        $this->validate($request, [
            'title' => 'required|string|min:1|max:100',
            'summary' => 'nullable|string|max:200',
            'body' => 'nullable|string',
        ]);
        $changed = false;
        $changedFields = [];
        $slug = Str::slug($request->input('title'));
        if (Newsroom::whereSlug($slug)->exists()) {
            $slug = $slug.'-'.Str::random(4);
        }
        $news = Newsroom::findOrFail($id);
        $fields = [
            'title' => 'string',
            'summary' => 'string',
            'body' => 'string',
            'category' => 'string',
            'show_timeline' => 'boolean',
            'auth_only' => 'boolean',
            'show_link' => 'boolean',
            'force_modal' => 'boolean',
            'published' => 'published',
        ];
        foreach ($fields as $field => $type) {
            switch ($type) {
                case 'string':
                    if ($request->{$field} != $news->{$field}) {
                        if ($field === 'title') {
                            $news->slug = $slug;
                        }
                        $news->{$field} = $request->{$field};
                        $changed = true;
                        array_push($changedFields, $field);
                    }
                    break;

                case 'boolean':
                    $state = $request->{$field} == 'on' ? true : false;
                    if ($state != $news->{$field}) {
                        $news->{$field} = $state;
                        $changed = true;
                        array_push($changedFields, $field);
                    }
                    break;
                case 'published':
                    $state = $request->{$field} == 'on' ? true : false;
                    $published = $news->published_at != null;
                    if ($state !== $published) {
                        $news->published_at = $state ? now() : null;
                        $changed = true;
                        array_push($changedFields, $field);
                    }
                    break;
            }
        }

        if ($changed) {
            $news->save();
        }
        $redirect = $news->published_at ? $news->permalink() : $news->editUrl();

        return redirect($redirect);
    }

    public function newsroomStore(Request $request): RedirectResponse
    {
        $this->validate($request, [
            'title' => 'required|string|min:1|max:100',
            'summary' => 'nullable|string|max:200',
            'body' => 'nullable|string',
        ]);
        $changed = false;
        $changedFields = [];
        $slug = Str::slug($request->input('title'));
        if (Newsroom::whereSlug($slug)->exists()) {
            $slug = $slug.'-'.Str::random(4);
        }
        $news = new Newsroom;
        $fields = [
            'title' => 'string',
            'summary' => 'string',
            'body' => 'string',
            'category' => 'string',
            'show_timeline' => 'boolean',
            'auth_only' => 'boolean',
            'show_link' => 'boolean',
            'force_modal' => 'boolean',
            'published' => 'published',
        ];
        foreach ($fields as $field => $type) {
            switch ($type) {
                case 'string':
                    // @phpstan-ignore-next-line
                    if ($request->{$field} != $news->{$field}) {
                        if ($field === 'title') {
                            $news->slug = $slug;
                        }
                        // @phpstan-ignore-next-line
                        $news->{$field} = $request->{$field};
                        $changed = true;
                        array_push($changedFields, $field);
                    }
                    break;

                case 'boolean':
                    $state = $request->{$field} == 'on' ? true : false;
                    // @phpstan-ignore-next-line
                    if ($state != $news->{$field}) {
                        // @phpstan-ignore-next-line
                        $news->{$field} = $state;
                        $changed = true;
                        array_push($changedFields, $field);
                    }
                    break;
                case 'published':
                    $state = $request->{$field} == 'on' ? true : false;
                    $published = $news->published_at != null;
                    if ($state !== $published) {
                        $news->published_at = $state ? now() : null;
                        $changed = true;
                        array_push($changedFields, $field);
                    }
                    break;
            }
        }

        if ($changed) {
            $news->save();
        }
        $redirect = $news->published_at ? $news->permalink() : $news->editUrl();

        return redirect($redirect);
    }

    public function diagnosticsHome(Request $request): View
    {
        return view('admin.diagnostics.home');
    }

    public function diagnosticsDecrypt(Request $request): JsonResponse
    {
        $this->validate($request, [
            'payload' => 'required',
        ]);

        $key = 'exception_report:';
        $decrypted = decrypt($request->input('payload'));

        if (! str_starts_with($decrypted, $key)) {
            abort(403, 'Can only decrypt error diagnostics');
        }

        $res = [
            'decrypted' => substr($decrypted, strlen($key)),
        ];

        return response()->json($res);
    }

    public function stories(Request $request): View
    {
        $stories = Story::with('profile')->latest()->paginate(10);
        $stats = StoryService::adminStats();

        return view('admin.stories.home', ['stories' => $stories, 'stats' => $stats]);
    }

    public function customEmojiHome(Request $request): RedirectResponse|View
    {
        if (! (bool) config_cache('federation.custom_emoji.enabled')) {
            return view('admin.custom-emoji.not-enabled');
        }
        $this->validate($request, [
            'sort' => 'sometimes|in:all,local,remote,duplicates,disabled,search',
        ]);

        if ($request->has('cc')) {
            Cache::forget('pf:admin:custom_emoji:stats');
            Cache::forget('pf:custom_emoji');

            return redirect(route('admin.custom-emoji'));
        }

        $sort = $request->input('sort') ?? 'all';

        if ($sort == 'search' && empty($request->input('q'))) {
            return redirect(route('admin.custom-emoji'));
        }

        $pg = db_is_pgsql();

        $emojis = CustomEmoji::when($sort, function ($query, $sort) use ($request, $pg) {
            if ($sort == 'all') {
                if ($pg) {
                    return $query->latest();
                }

                return $query->groupBy('shortcode')->latest();
            }
            if ($sort == 'local') {
                return $query->latest()->where('domain', '=', config('pixelfed.domain.app'));
            }
            if ($sort == 'remote') {
                return $query->latest()->where('domain', '!=', config('pixelfed.domain.app'));
            }
            if ($sort == 'duplicates') {
                return $query->latest()->duplicateShortcodes();
            }
            if ($sort == 'disabled') {
                return $query->latest()->whereDisabled(true);
            }
            if ($sort == 'search') {
                $q = $query
                    ->latest()
                    ->where('shortcode', 'like', '%'.$request->input('q').'%')
                    ->orWhere('domain', 'like', '%'.$request->input('q').'%');
                if (! $request->has('dups')) {
                    if (! $pg) {
                        $q = $q->groupBy('shortcode');
                    }
                }

                return $q;
            }
        })
            ->simplePaginate(10)
            ->withQueryString();

        $stats = Cache::remember('pf:admin:custom_emoji:stats', 43200, function () use ($pg) {
            $res = [
                'total' => CustomEmoji::count(),
                'active' => CustomEmoji::whereDisabled(false)->count(),
                'remote' => CustomEmoji::where('domain', '!=', config('pixelfed.domain.app'))->count(),
            ];

            if ($pg) {
                $res['duplicate'] = CustomEmoji::select('shortcode')->duplicateShortcodes()->count();
            } else {
                $res['duplicate'] = CustomEmoji::duplicateShortcodes()->count();
            }

            return $res;
        });

        return view('admin.custom-emoji.home', ['emojis' => $emojis, 'sort' => $sort, 'stats' => $stats]);
    }

    public function customEmojiToggleActive(Request $request, $id): RedirectResponse
    {
        abort_unless((bool) config_cache('federation.custom_emoji.enabled'), 404);
        $emoji = CustomEmoji::findOrFail($id);
        $emoji->disabled = ! $emoji->disabled;
        $emoji->save();
        $key = CustomEmoji::CACHE_KEY.str_replace(':', '', $emoji->shortcode);
        Cache::forget($key);
        Cache::forget('pf:custom_emoji');

        return redirect()->back();
    }

    public function customEmojiAdd(Request $request): View
    {
        abort_unless((bool) config_cache('federation.custom_emoji.enabled'), 404);

        return view('admin.custom-emoji.add');
    }

    public function customEmojiStore(Request $request): RedirectResponse
    {
        abort_unless((bool) config_cache('federation.custom_emoji.enabled'), 404);
        $this->validate($request, [
            'shortcode' => [
                'required',
                'min:3',
                'max:80',
                'starts_with::',
                'ends_with::',
                Rule::unique('custom_emoji')->where(function ($query) use ($request) {
                    return $query->whereDomain(config('pixelfed.domain.app'))
                        ->whereShortcode($request->input('shortcode'));
                }),
            ],
            'emoji' => 'required|file|mimes:jpg,png|max:'.(config('federation.custom_emoji.max_size') / 1000),
        ]);

        $emoji = new CustomEmoji;
        $emoji->shortcode = $request->input('shortcode');
        $emoji->domain = config('pixelfed.domain.app');
        $emoji->save();

        $fileName = $emoji->id.'.'.$request->emoji->extension();
        $request->emoji->storePubliclyAs('public/emoji', $fileName);
        $emoji->media_path = 'emoji/'.$fileName;
        $emoji->save();
        Cache::forget('pf:custom_emoji');

        return redirect(route('admin.custom-emoji'));
    }

    public function customEmojiDelete(Request $request, $id): RedirectResponse
    {
        abort_unless((bool) config_cache('federation.custom_emoji.enabled'), 404);
        $emoji = CustomEmoji::findOrFail($id);
        Storage::delete("public/{$emoji->media_path}");
        Cache::forget('pf:custom_emoji');
        Cache::forget(CustomEmoji::CACHE_KEY.str_replace(':', '', $emoji->shortcode));
        $emoji->delete();

        return redirect(route('admin.custom-emoji'));
    }

    public function customEmojiShowDuplicates(Request $request, $id): View
    {
        abort_unless((bool) config_cache('federation.custom_emoji.enabled'), 404);
        $emoji = CustomEmoji::orderBy('id')->whereDisabled(false)->whereShortcode($id)->firstOrFail();
        $emojis = CustomEmoji::whereShortcode($id)->where('id', '!=', $emoji->id)->cursorPaginate(10);

        return view('admin.custom-emoji.duplicates', ['emoji' => $emoji, 'emojis' => $emojis]);
    }

    public function rolesHome(Request $request): View
    {
        return view('admin.roles.index');
    }

    public function rolesBrowse(Request $request): View
    {
        return view('admin.roles.browse');
    }

    public function profilesApiList(Request $request)
    {
        $this->validate($request, [
            'filter' => 'sometimes|in:all,cw,unlisted,banned,newest',
        ]);
        $filter = $request->input('filter');

        $res = Profile::whereNull('user_id')
            ->when($filter, function ($q, $filter) {
                if ($filter === 'cw') {
                    return $q->where('cw', true);
                }
                if ($filter === 'unlisted') {
                    return $q->where('unlisted', true);
                }
                if ($filter === 'banned') {
                    return $q->where('status', 'banned');
                }
                if ($filter === 'newest') {
                    return $q->orderByDesc('id');
                }

                return $q;
            })
            ->cursorPaginate(10)
            ->withQueryString();

        return AdminProfile::collection($res);
    }

    public function profilesHandleAction(Request $request): array
    {
        $this->validate($request, [
            'id' => 'required|exists:profiles',
            'action' => 'required|in:mark-all-cw,unlist-all,refetch,purge',
        ]);

        $profile = Profile::findOrFail($request->input('id'));
        $action = $request->input('action');
        AdminProfileActionPipeline::dispatch($profile, $action);

        return [200];
    }
}
