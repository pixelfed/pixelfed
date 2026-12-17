<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Services\WebUiBuildService;
use Illuminate\Http\JsonResponse;

class WebUiBuildController extends Controller
{
    public function show(): JsonResponse
    {
        return response()
            ->json(['build' => WebUiBuildService::current()])
            ->header('Cache-Control', 'public, max-age=60');
    }
}
