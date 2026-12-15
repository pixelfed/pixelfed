<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Models\Portfolio;
use App\Models\PortfolioItem;
use App\Models\User;
use App\Services\AccountService;
use App\Services\PortfolioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PortfolioController extends BaseSettingsController
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json($this->present($user, PortfolioService::forUser($user)));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $rules = [
            'active' => ['sometimes', 'boolean'],
            'template' => ['sometimes', 'string', Rule::in(PortfolioService::TEMPLATES)],
            'layout' => ['sometimes', 'string', Rule::in(PortfolioService::LAYOUTS)],
            'columns' => ['sometimes', 'integer', Rule::in(PortfolioService::COLUMNS)],
            'shape' => ['sometimes', 'string', Rule::in(PortfolioService::SHAPES)],
            'spacing' => ['sometimes', 'string', Rule::in(PortfolioService::SPACINGS)],
            'theme' => ['sometimes', 'string', Rule::in(PortfolioService::THEMES)],
            'font' => ['sometimes', 'string', Rule::in(PortfolioService::FONTS)],
            'source' => ['sometimes', 'string', Rule::in(PortfolioService::SOURCES)],
            'sensitive' => ['sometimes', 'string', Rule::in(PortfolioService::SENSITIVE_MODES)],
            'title' => ['sometimes', 'nullable', 'string', 'max:'.PortfolioService::TITLE_LIMIT],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:'.PortfolioService::TAGLINE_LIMIT],
            'statement' => ['sometimes', 'nullable', 'string', 'max:'.PortfolioService::STATEMENT_LIMIT],
            'cv' => ['sometimes', 'nullable', 'string', 'max:'.PortfolioService::CV_LIMIT],
            'cv_label' => ['sometimes', 'nullable', 'string', 'max:'.PortfolioService::CV_LABEL_LIMIT],
            'custom_colors' => ['sometimes', 'array'],
            'custom_colors.background' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'custom_colors.text' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'custom_colors.accent' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'cover_status_id' => ['sometimes', 'nullable', 'string', 'regex:/^\d+$/'],
            'galleries' => ['sometimes', 'array', 'max:'.PortfolioService::MAX_GALLERIES],
            'galleries.*' => ['string', 'regex:/^\d+$/'],
        ];

        foreach (array_merge(array_keys(PortfolioService::COLUMN_TOGGLES), PortfolioService::META_TOGGLES) as $key) {
            $rules[$key] = ['sometimes', 'boolean'];
        }

        $this->validate($request, $rules);

        $profileId = (int) $user->profile_id;

        if ($request->boolean('active') && ! $this->available($user)) {
            throw ValidationException::withMessages([
                'active' => 'Portfolios are only available for public accounts.',
            ]);
        }

        $input = $request->only(array_keys(array_filter($rules, fn ($rule, $key) => ! str_contains($key, '.'), ARRAY_FILTER_USE_BOTH)));

        if (array_key_exists('galleries', $input)) {
            $input['galleries'] = PortfolioService::validGalleryIds($profileId, (array) $input['galleries']);
        }

        if (! empty($input['cover_status_id']) && ! PortfolioService::validStatusIds($profileId, [$input['cover_status_id']], true)) {
            throw ValidationException::withMessages([
                'cover_status_id' => 'Choose one of your public photo posts.',
            ]);
        }

        $portfolio = PortfolioService::forUser($user);
        PortfolioService::update($portfolio, $input);

        return $this->json($this->present($user, $portfolio->fresh()));
    }

    public function items(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $portfolio = PortfolioService::forUser($user);

        return $this->json([
            'data' => PortfolioService::items($portfolio),
            'meta' => ['limit' => PortfolioService::MAX_ITEMS],
        ]);
    }

    public function updateItems(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'ids' => ['present', 'array', 'max:'.PortfolioService::MAX_ITEMS],
            'ids.*' => ['string', 'distinct', 'regex:/^\d+$/'],
        ]);

        $ids = array_values(array_map('strval', (array) $request->input('ids', [])));
        $valid = PortfolioService::validStatusIds((int) $user->profile_id, $ids);

        if (count($valid) !== count($ids)) {
            throw ValidationException::withMessages([
                'ids' => 'Only your public photo and video posts can be in your portfolio.',
            ]);
        }

        $portfolio = PortfolioService::forUser($user);
        PortfolioService::setItems($portfolio, $valid);

        return $this->json([
            'data' => PortfolioService::items($portfolio),
            'meta' => ['limit' => PortfolioService::MAX_ITEMS],
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        $this->validate($request, [
            'source' => ['sometimes', 'string', Rule::in(PortfolioService::SOURCES)],
            'sensitive' => ['sometimes', 'string', Rule::in(PortfolioService::SENSITIVE_MODES)],
            'galleries' => ['sometimes', 'nullable', 'string', 'regex:/^[\d,]*$/'],
            'cover_status_id' => ['sometimes', 'nullable', 'string', 'regex:/^\d+$/'],
        ]);

        $portfolio = PortfolioService::forUser($user);
        $settings = PortfolioService::settings($portfolio);
        $profileId = (int) $user->profile_id;

        foreach (['source', 'sensitive'] as $key) {
            if ($request->filled($key)) {
                $settings[$key] = (string) $request->input($key);
            }
        }

        if ($request->has('galleries')) {
            $ids = array_filter(explode(',', (string) $request->input('galleries', '')));
            $settings['galleries'] = PortfolioService::validGalleryIds($profileId, $ids);
        }

        if ($request->has('cover_status_id')) {
            $settings['cover_status_id'] = $request->input('cover_status_id') ?: null;
        }

        return $this->json([
            'posts' => PortfolioService::posts($portfolio, $settings, null, null, PortfolioService::PAGE_SIZE, true)['data'],
            'galleries' => PortfolioService::galleries($portfolio, $settings, true, true),
            'cover' => PortfolioService::cover($portfolio, $settings),
        ]);
    }

    protected function present(User $user, Portfolio $portfolio): array
    {
        $settings = PortfolioService::settings($portfolio);
        $account = AccountService::get($user->profile_id, true) ?? ['id' => $user->profile_id, 'username' => $user->username];
        $privacy = AccountService::getAccountSettings($user->profile_id);

        return [
            'settings' => $settings,
            'url' => PortfolioService::url((string) $user->username),
            'rss_url' => PortfolioService::rssUrl((string) $user->username),
            'account' => PortfolioService::account($account, PortfolioService::revealAll($settings)),
            'available' => $this->available($user),
            'searchable' => (bool) ($privacy['crawlable'] ?? true) && (bool) ($privacy['indexable'] ?? true),
            'items_count' => PortfolioItem::where('portfolio_id', $portfolio->id)->count(),
            'limits' => [
                'items' => PortfolioService::MAX_ITEMS,
                'galleries' => PortfolioService::MAX_GALLERIES,
                'title' => PortfolioService::TITLE_LIMIT,
                'tagline' => PortfolioService::TAGLINE_LIMIT,
                'statement' => PortfolioService::STATEMENT_LIMIT,
                'cv' => PortfolioService::CV_LIMIT,
                'cv_label' => PortfolioService::CV_LABEL_LIMIT,
            ],
        ];
    }

    protected function available(User $user): bool
    {
        return $user->profile && ! $user->profile->is_private;
    }
}
