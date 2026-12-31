<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Services\BrandImageService;
use App\Services\BrandingService;
use App\Services\ServerBannerService;
use App\Util\BrandPalette;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrandingController extends AdminApiController
{
    private const SLOT_NAMES = [
        'logo' => 'logo',
        'logo_dark' => 'dark mode logo',
        'icon' => 'icon',
        'icon_dark' => 'dark mode icon',
        'favicon' => 'browser tab icon',
        'app' => 'app icon',
        'link' => 'link preview',
        'email' => 'email logo',
        'wide' => 'wide logo',
        'banner' => 'banner',
        'login' => 'login page picture',
        'avatar' => 'new account picture',
    ];

    public function preview(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        $data = $request->validate(['color' => 'required|string|regex:/^#[0-9a-f]{6}$/i']);

        return $this->json(BrandingService::preview($data['color']));
    }

    public function upload(Request $request, string $slot): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);
        $name = self::SLOT_NAMES[$slot];
        [$width, $height] = BrandImageService::SLOTS[$slot]['min'];

        $request->validate(['image' => BrandImageService::rules($slot), 'key' => 'sometimes|string|max:60'], [
            'image.dimensions' => "The {$name} must be at least {$width} by {$height} pixels.",
            'image.max' => "The {$name} must be 10 MB or smaller.",
            'image.mimes' => "The {$name} must be a JPEG, PNG or WebP.",
        ]);

        if ($slot === 'banner') {
            ServerBannerService::put(BrandImageService::jpeg($request->file('image')));
        }

        $copied = BrandImageService::store($slot, $request->file('image'), $request->filled('key') ? ['key' => $request->input('key')] : []);

        $this->audit($actor, 'settings.branding_image', null, null, ['image' => $slot]);

        return $this->json($this->payload($copied ? null : 'Saved on this server, but it could not be copied to cloud storage.'));
    }

    public function remove(Request $request, string $slot): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        if ($slot === 'logo') {
            BrandImageService::remove('logo_dark');
        }

        if ($slot === 'banner') {
            ServerBannerService::remove();
        }

        BrandImageService::remove($slot);

        $this->audit($actor, 'settings.branding_image_removed', null, null, ['image' => $slot]);

        return $this->json($this->payload());
    }

    public function checkCloud(Request $request): JsonResponse
    {
        $this->staff($request, 'settings', true);

        abort_unless(BrandImageService::cloudReady(), 422, 'Set up cloud storage first.');

        $problem = BrandImageService::checkCloud();

        abort_if($problem !== null, 422, (string) $problem);

        return $this->json(['ok' => true]);
    }

    public function copyToCloud(Request $request, string $slot): JsonResponse
    {
        $this->staff($request, 'settings', true);

        abort_unless(BrandImageService::cloudReady() && BrandImageService::copyToCloud($slot), 422, 'The '.self::SLOT_NAMES[$slot].' could not be copied to your bucket.');

        return $this->json(['ok' => true]);
    }

    public function cloud(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);
        $on = $request->validate(['enabled' => 'required|boolean'])['enabled'];

        abort_if($on && ! BrandImageService::cloudReady(), 422, 'Set up cloud storage first.');

        BrandingService::update(['cloud' => $on ? '1' : '0']);

        $this->audit($actor, 'settings.branding_cloud', null, null, ['enabled' => (bool) $on]);

        return $this->json($this->payload());
    }

    public static function rules(): array
    {
        return [
            'branding' => 'sometimes|array',
            'branding.logo' => 'sometimes|string|in:'.implode(',', BrandingService::LOGOS),
            'branding.color' => 'sometimes|string|regex:/^#[0-9a-f]{6}$/i',
            'branding.level' => 'sometimes|string|in:'.implode(',', BrandPalette::LEVELS),
            'branding.login_layout' => 'sometimes|string|in:'.implode(',', BrandingService::LOGIN_LAYOUTS),
        ];
    }

    private function payload(?string $warning = null): array
    {
        return ['brand' => BrandingService::admin(), 'banner' => ServerBannerService::url(), 'warning' => $warning];
    }
}
