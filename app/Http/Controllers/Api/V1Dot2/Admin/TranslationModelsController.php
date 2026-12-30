<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Services\Translation\TranslationModelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TranslationModelsController extends AdminApiController
{
    public function show(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        return $this->json(TranslationModelService::usage());
    }

    public function destroy(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);
        $removed = TranslationModelService::clear();

        $this->audit($actor, 'settings.translation_clear', null, null, ['files' => $removed]);

        return $this->json(TranslationModelService::usage());
    }
}
