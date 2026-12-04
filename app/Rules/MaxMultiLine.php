<?php

namespace App\Rules;

// TODO: InvokableRule is deprecated, move to ValidationRule and re-enable this rule
// use Illuminate\Contracts\Validation\InvokableRule;
use Illuminate\Support\Str;
use Illuminate\Translation\PotentiallyTranslatedString;

// TODO: re-add `implements InvokableRule` (deprecated) or port to ValidationRule
class MaxMultiLine // implements InvokableRule
{
    private $maxCharacters;

    public function __construct($maxCharacters)
    {
        $this->maxCharacters = $maxCharacters;
    }

    /**
     * Run the validation rule.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @param  \Closure(string): PotentiallyTranslatedString  $fail
     * @return void
     */
    public function __invoke($attribute, $value, $fail)
    {
        $realCount = Str::length($value) - Str::substrCount($value, "\r\n");

        if ($realCount > $this->maxCharacters) {
            $fail('validation.max.string')->translate(['max' => $this->maxCharacters]);
        }
    }
}
