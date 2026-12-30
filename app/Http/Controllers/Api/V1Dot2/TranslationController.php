<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Translation\TranslationModelService;
use App\Services\Translation\TranslationSettingsService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TranslationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($this->user($request)));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $data = $request->validate([
            'languages' => 'sometimes|array|max:'.TranslationSettingsService::MAX_LANGUAGES,
            'languages.*' => 'string|max:35',
            'auto' => ['sometimes', 'string', Rule::in(TranslationSettingsService::AUTO)],
        ]);

        TranslationSettingsService::save($user, $data);

        return response()->json($this->payload($user));
    }

    public function catalog(Request $request): JsonResponse
    {
        $this->user($request);
        abort_unless(TranslationModelService::serves(), 404);

        try {
            $catalog = TranslationModelService::catalog();
        } catch (RuntimeException) {
            abort(502, "Mozilla's model list is unavailable right now.");
        }

        return response()->json($catalog, 200, ['Cache-Control' => 'private, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }

    public function file(Request $request, string $hash): BinaryFileResponse
    {
        $this->user($request);
        abort_unless(TranslationModelService::serves(), 404);

        try {
            $record = TranslationModelService::record($hash);
            abort_unless($record !== null, 404);
            $path = TranslationModelService::fetch($record);
        } catch (LockTimeoutException) {
            abort(503, 'This file is still downloading. Try again shortly.');
        } catch (RuntimeException) {
            abort(502, "This file didn't download from Mozilla.");
        }

        return response()->file($path, [
            'Content-Type' => 'application/zstd',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(User $user): array
    {
        return [
            'enabled' => TranslationModelService::enabled(),
            'source' => TranslationModelService::source(),
            'interface' => TranslationSettingsService::interfaceLanguage($user),
            ...TranslationSettingsService::get($user),
        ];
    }
}
