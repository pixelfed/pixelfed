<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AccountService;
use App\Services\SuggestionDismissalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuggestionsController extends Controller
{
    public function destroy(Request $request, string $id): JsonResponse
    {
        abort_if(! $request->user() || ! $request->user()->token(), 403);
        abort_unless($request->user()->tokenCan('write'), 403);

        abort_unless(AccountService::get($id, true), 404);

        SuggestionDismissalService::dismiss((int) $request->user()->profile_id, (int) $id);

        return response()->json(new \stdClass);
    }
}
