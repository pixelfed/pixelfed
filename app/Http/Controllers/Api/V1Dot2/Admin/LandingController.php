<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Profile;
use App\Services\LandingContentService;
use App\Services\LandingLayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LandingController extends AdminApiController
{
    public function creators(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        $data = $request->validate([
            'q' => 'required|string|min:1|max:60',
        ]);

        $q = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], ltrim(trim($data['q']), '@'));

        $profiles = Profile::query()
            ->whereNull('domain')
            ->whereNotNull('user_id')
            ->where(fn ($query) => $query->where('username', 'like', $q.'%')->orWhere('name', 'like', '%'.$q.'%'))
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', 'delete'))
            ->orderByDesc('followers_count')
            ->limit(8)
            ->get();

        return $this->json($profiles->map(fn (Profile $profile) => LandingContentService::adminRow($profile))->values());
    }

    public function qualifying(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        $data = $request->validate([
            'min_likes' => 'required|integer|min:0|max:'.LandingContentService::MAX_MIN_LIKES,
        ]);

        return $this->json(['count' => LandingContentService::qualifying((int) $data['min_likes'])]);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        $data = $request->validate(array_merge([
            'layout' => 'required|string|in:'.implode(',', array_keys(LandingLayoutService::SECTIONS)),
            'min_likes' => 'required|integer|min:0|max:'.LandingContentService::MAX_MIN_LIKES,
            'creators' => 'sometimes|array|max:'.LandingContentService::MAX_CREATORS,
            'creators.*' => 'distinct|string|regex:/^\d{1,20}$/',
        ], LandingLayoutService::rules('layouts')));

        $data['min_likes'] = (int) $data['min_likes'];
        $data['creators'] ??= [];

        return $this->json(LandingContentService::payload($data));
    }
}
