<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\FractalService;
use App\Services\Klipy\KlipyException;
use App\Services\Klipy\KlipyMedia;
use App\Services\Klipy\KlipyService;
use App\Services\UserRoleService;
use App\Transformer\Api\MediaTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KlipyController extends Controller
{
    public function trending(Request $request, string $type): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $this->validate($request, ['page' => 'sometimes|integer|min:1|max:50']);

        return $this->results(fn () => KlipyService::trending($type, (int) $request->input('page', 1), $user->profile_id));
    }

    public function search(Request $request, string $type): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $this->validate($request, [
            'q' => 'required|string|max:100',
            'page' => 'sometimes|integer|min:1|max:50',
        ]);

        $query = trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('q')));

        if ($query === '') {
            return $this->json(['items' => [], 'page' => 1, 'has_next' => false]);
        }

        return $this->results(fn () => KlipyService::search($type, $query, (int) $request->input('page', 1), $user->profile_id));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $this->validate($request, [
            'item' => 'required|array',
            'description' => 'sometimes|nullable|string|max:'.(int) config_cache('pixelfed.max_altext_length'),
        ]);

        $item = KlipyService::verify((array) $request->input('item'));

        abort_if($item === null, 422, 'That GIF could not be added. Pick it again.');

        $media = KlipyMedia::create($user, $item, $request->input('description'));

        return $this->json(FractalService::item($media, new MediaTransformer), 201);
    }

    protected function viewer(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        abort_unless(KlipyService::enabled(), 404, 'GIFs are turned off on this server.');
        abort_if(UserRoleService::denies($user, 'can-comment') && UserRoleService::denies($user, 'can-direct-message'), 403, 'Invalid permissions for this action');

        return $user;
    }

    /**
     * @param  callable(): array<string, mixed>  $fetch
     */
    protected function results(callable $fetch): JsonResponse
    {
        try {
            return $this->json($fetch());
        } catch (KlipyException $e) {
            return $this->json(['message' => $e->getMessage()], 502);
        }
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
