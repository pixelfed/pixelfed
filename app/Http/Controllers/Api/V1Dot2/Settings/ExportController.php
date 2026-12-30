<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Services\Account\AccountExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends BaseSettingsController
{
    public const TYPES = AccountExportService::TYPES;

    public function download(Request $request, string $type): StreamedResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        abort_unless(in_array($type, self::TYPES, true), 404);

        $this->confirmPassword($request, $user);

        return AccountExportService::download($user->profile, $type);
    }
}
