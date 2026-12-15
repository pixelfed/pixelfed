<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Jobs\ProfilePipeline\FederateActorUpdate;
use App\Services\ProfileFieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LinksController extends BaseSettingsController
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json(ProfileFieldService::settings($user->profile));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'website' => 'present|nullable|string|max:120',
            'fields' => 'present|array|max:'.ProfileFieldService::LOCAL_LIMIT,
            'fields.*' => 'array',
            'fields.*.name' => 'nullable|string|max:'.ProfileFieldService::NAME_MAX,
            'fields.*.value' => 'nullable|string|max:'.ProfileFieldService::VALUE_MAX,
        ]);

        $errors = [];
        $fields = array_values((array) $request->input('fields', []));

        foreach ($fields as $index => $field) {
            $name = ProfileFieldService::cleanText($field['name'] ?? '', ProfileFieldService::NAME_MAX);
            $value = ProfileFieldService::cleanText($field['value'] ?? '', ProfileFieldService::VALUE_MAX);

            if ($name === '' && $value !== '') {
                $errors["fields.{$index}.name"] = 'Add a label for this field.';
            } elseif ($value === '' && $name !== '') {
                $errors["fields.{$index}.value"] = 'Add a value or remove the label.';
            }
        }

        $raw = trim((string) $request->input('website', ''));

        if ($raw !== '' && ! preg_match('~^https?://~i', $raw)) {
            $raw = 'https://'.$raw;
        }
        $website = $raw === '' ? null : ProfileFieldService::cleanWebsite($raw);

        if ($raw !== '' && $website === null) {
            $errors['website'] = 'Use a full link starting with https://, like https://example.com.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $profile = $user->profile;
        $websiteChanged = $website !== $profile->website;

        if ($websiteChanged) {
            $profile->website = $website;
            $profile->save();
        }

        $fieldsChanged = ProfileFieldService::saveLocal($profile, $fields);

        if ($websiteChanged || $fieldsChanged) {
            FederateActorUpdate::dispatch((int) $profile->id)->onQueue('low');
        }

        return $this->json(ProfileFieldService::settings($profile->fresh()));
    }
}
