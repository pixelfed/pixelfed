<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Services\SitePageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SitePagesController extends Controller
{
    public function show(Request $request, string $page): JsonResponse
    {
        $res = SitePageService::get($page);

        abort_unless($res, 404, 'Record not found');

        return response()->json($res, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
