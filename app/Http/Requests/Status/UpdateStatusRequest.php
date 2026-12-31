<?php

namespace App\Http\Requests\Status;

use App\Util\Media\License;
use Illuminate\Validation\Rule;

class UpdateStatusRequest extends StoreStatusEditRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'license' => ['sometimes', 'nullable', 'integer', Rule::in(License::keys())],
        ];
    }
}
