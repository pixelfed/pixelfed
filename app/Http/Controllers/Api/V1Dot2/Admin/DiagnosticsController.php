<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Services\Admin\DiagnosticsService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class DiagnosticsController extends AdminApiController
{
    private const REPORT_PREFIX = 'exception_report:';

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'diagnostics');

        $fresh = $request->boolean('fresh');

        if ($fresh && ! RateLimiter::attempt('pf:admin:diagnostics:run:'.$actor->id, 6, fn () => true, 60)) {
            $fresh = false;
        }

        return $this->json(DiagnosticsService::run($actor->username, $fresh));
    }

    public function decrypt(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'diagnostics', true);

        $data = $request->validate([
            'payload' => 'required|string|max:20000',
        ]);

        try {
            $decrypted = decrypt(trim($data['payload']));
        } catch (DecryptException) {
            abort(422, 'That code could not be read. Copy the whole code from the error page.');
        }

        abort_unless(is_string($decrypted) && str_starts_with($decrypted, self::REPORT_PREFIX), 422, 'Only codes from the error page can be read here.');

        $this->audit($actor, 'diagnostics.decrypt');

        return $this->json(['message' => substr($decrypted, strlen(self::REPORT_PREFIX))]);
    }
}
