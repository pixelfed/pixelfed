<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\User;
use App\Services\CameraService;
use App\Services\Media\CameraDetails;
use App\Services\Media\ExifReader;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MediaCameraController extends Controller
{
    public const int MAX_READ_BLOCK = 16384;

    public function index(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        $this->validate($request, [
            'ids' => 'required|array|min:1|max:20',
            'ids.*' => 'integer|min:1',
        ]);

        $items = $this->owned($user, $request->input('ids'))
            ->map(fn (Media $media) => $this->format($media))
            ->values();

        return $this->json(['data' => $items, 'mode' => CameraDetails::mode()]);
    }

    public function visibility(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $this->ensureEnabled();

        $this->validate($request, [
            'ids' => 'required|array|min:1|max:20',
            'ids.*' => 'integer|min:1',
            'hidden' => 'required|boolean',
        ]);

        $hidden = $request->boolean('hidden');
        $media = $this->owned($user, $request->input('ids'));

        foreach ($media as $item) {
            $state = CameraDetails::read($item->metadata);
            $state['hidden'] = $hidden;
            $item->metadata = CameraDetails::encode($state);
            $item->save();
        }

        $media->pluck('status_id')->filter()->unique()->each(fn ($id) => CameraService::forget($id));

        return $this->json(['data' => $media->map(fn (Media $item) => $this->format($item))->values()]);
    }

    public function read(Request $request): JsonResponse
    {
        $this->authorizeRequest($request, 'read');
        $this->ensureEnabled();

        $this->validate($request, [
            'exif' => 'required|array|min:1|max:20',
            'exif.*' => 'nullable|string|max:'.self::MAX_READ_BLOCK,
        ]);

        $data = array_map(function (mixed $block): ?array {
            $bytes = is_string($block) ? base64_decode($block, true) : false;
            $exif = $bytes === false || $bytes === '' ? null : ExifReader::parseBlock($bytes);

            return $exif === null ? null : CameraDetails::fromExif($exif);
        }, array_values((array) $request->input('exif')));

        return $this->json(['data' => $data]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');
        $this->ensureEnabled();

        $this->validate($request, [
            'reset' => 'sometimes|boolean',
            'camera' => 'sometimes|nullable|string|max:'.CameraDetails::MAX_TEXT,
            'lens' => 'sometimes|nullable|string|max:'.CameraDetails::MAX_TEXT,
            'software' => 'sometimes|nullable|string|max:'.CameraDetails::MAX_TEXT,
            'focal_length' => 'sometimes|nullable|numeric|min:0.1|max:5000',
            'focal_length_35mm' => 'sometimes|nullable|integer|min:1|max:5000',
            'aperture' => 'sometimes|nullable|numeric|min:0.5|max:128',
            'shutter' => ['sometimes', 'nullable', 'string', 'max:12', 'regex:'.CameraDetails::SHUTTER_PATTERN],
            'iso' => 'sometimes|nullable|integer|min:1|max:10000000',
            'exposure_bias' => 'sometimes|nullable|numeric|min:-20|max:20',
            'flash' => 'sometimes|nullable|boolean',
            'taken_at' => ['sometimes', 'nullable', 'string', 'regex:'.CameraDetails::TAKEN_PATTERN],
        ]);

        $media = $this->owned($user, [$id])->first();

        if (! $media instanceof Media) {
            abort(404);
        }

        $state = CameraDetails::read($media->metadata);

        if ($request->boolean('reset')) {
            $state['camera'] = $state['source'];
        } else {
            $input = $request->only(CameraDetails::FIELDS);
            $state['camera'] = CameraDetails::fromInput($input, $state['camera'] ?? $state['source']);

            if (($input['taken_at'] ?? null) !== null && ! isset($state['camera']['taken_at'])) {
                throw ValidationException::withMessages(['taken_at' => 'Enter a real date and time.']);
            }
        }

        $media->metadata = CameraDetails::encode($state);
        $media->save();

        CameraService::forget($media->status_id);

        return $this->json($this->format($media));
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return Collection<int, Media>
     */
    protected function owned(User $user, array $ids): Collection
    {
        return Media::query()
            ->whereIn('id', array_map('intval', $ids))
            ->where('profile_id', $user->profile_id)
            ->get(['id', 'status_id', 'profile_id', 'metadata']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function format(Media $media): array
    {
        $state = CameraDetails::read($media->metadata);

        return [
            'id' => (string) $media->id,
            'status_id' => $media->status_id ? (string) $media->status_id : null,
            'hidden' => $state['hidden'],
            'edited' => $state['camera'] !== $state['source'],
            'source' => $state['source'],
            'camera' => $state['camera'],
        ];
    }

    protected function ensureEnabled(): void
    {
        abort_if(! CameraDetails::enabled(), 403, 'Camera details are turned off on this server.');
    }

    protected function authorizeRequest(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
