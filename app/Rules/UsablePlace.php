<?php

namespace App\Rules;

use App\Services\PlaceService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UsablePlace implements ValidationRule
{
    public function __construct(
        protected ?int $keep = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (PlaceService::usableId($value, $this->keep) === null) {
            $fail('That place is not available.');
        }
    }
}
