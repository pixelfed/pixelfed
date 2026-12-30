<?php

namespace App\Http\Controllers;

use App\Models\StarterKitItem;
use App\Services\StarterKitFederationService;
use App\Services\StarterKitService;
use App\Services\WebUiMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StarterKitController extends Controller
{
    public function show(Request $request, $id): Response
    {
        $kit = StarterKitService::find($id);

        if ($request->wantsJson() && StarterKitFederationService::enabled()) {
            abort_unless($kit !== null && ! $kit->hidden_at, 404);

            return StarterKitFederationService::response(StarterKitFederationService::document($kit));
        }

        $viewerId = $request->user()?->profile_id;
        $kit ??= StarterKitService::findAny($id);

        if (! $kit || ! StarterKitService::canView($kit, $viewerId ? (int) $viewerId : null)) {
            return response()->view('webui', ['meta' => WebUiMeta::notFound()], 404)->header('Vary', 'Accept');
        }

        return response()->view('webui', ['meta' => WebUiMeta::starterKit($kit)])->header('Vary', 'Accept');
    }

    public function item(Request $request, $id, $itemId): JsonResponse
    {
        abort_unless(StarterKitFederationService::enabled(), 404);

        $kit = StarterKitService::find($id);
        abort_unless($kit !== null && ! $kit->hidden_at && is_numeric($itemId), 404);

        $item = StarterKitItem::query()
            ->with('profile')
            ->where('starter_kit_id', $kit->id)
            ->where('state', StarterKitItem::STATE_ACCEPTED)
            ->find((int) $itemId);

        $object = $item ? StarterKitFederationService::itemObject($item, true) : null;
        abort_unless($object !== null, 404);

        return StarterKitFederationService::response($object);
    }
}
