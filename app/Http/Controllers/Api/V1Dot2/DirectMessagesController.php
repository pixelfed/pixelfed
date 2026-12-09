<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\DirectConversationController;
use App\Services\DirectMessageLinkService;
use App\Services\DirectMessagePayloadService;
use App\Services\DirectMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectMessagesController extends DirectConversationController
{
    public function __construct(
        DirectMessageService $service,
        DirectMessagePayloadService $payloads,
        protected DirectMessageLinkService $links,
    ) {
        parent::__construct($service, $payloads);
    }

    public function feed(Request $request, $id): JsonResponse
    {
        $page = $this->messages($request, $id)->getData(true);
        $page['data'] = $this->links->decorate($page['data'], $request->user());

        return response()->json($page, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function compose(Request $request, $id): JsonResponse
    {
        $this->validate($request, [
            'link_preview' => 'sometimes|boolean',
        ]);

        $meta = $request->has('link_preview') && ! $request->boolean('link_preview') ? ['link_preview' => false] : null;
        $message = $this->deliver($request, $id, $meta);
        $payload = $this->links->decorate([$this->payloads->message($message, (int) $request->user()->profile_id)], $request->user());

        return response()->json($payload[0], 201, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->authorizeRequest($request, 'read');

        $this->validate($request, [
            'url' => 'required|string|max:2000|starts_with:http://,https://',
        ]);

        return response()->json(
            $this->links->preview((string) $request->input('url'), $request->user()),
            200,
            [],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }
}
