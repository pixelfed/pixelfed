<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\EmojiPreference;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EmojiPreferencesController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json(EmojiPreference::forProfile((int) $user->profile_id)->toApi());
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'skin_tone' => 'sometimes|integer|min:0|max:5',
            'uses' => 'sometimes|array|max:50',
            'uses.*.emoji' => 'required|string|max:64',
            'uses.*.count' => 'sometimes|integer|min:1|max:100',
        ]);

        $uses = [];
        foreach ($request->input('uses', []) as $index => $use) {
            $key = EmojiPreference::key((string) $use['emoji']);
            if ($key === null) {
                throw ValidationException::withMessages(["uses.{$index}.emoji" => 'This is not an emoji.']);
            }
            $uses[$key] = ($uses[$key] ?? 0) + (int) ($use['count'] ?? 1);
        }

        $preference = EmojiPreference::forProfile((int) $user->profile_id);

        if ($request->has('skin_tone')) {
            $preference->skin_tone = $request->integer('skin_tone');
        }

        if ($uses) {
            $preference->record($uses);
        }

        $preference->save();

        return $this->json($preference->toApi());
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
