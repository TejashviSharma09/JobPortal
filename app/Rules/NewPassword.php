<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class NewPassword implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Bcrypt accepts at most 72 bytes; reject rather than silently truncate.
        if (is_string($value) && strlen($value) > 72) {
            $fail(__('The password must not exceed 72 bytes.'));
        } elseif (is_string($value) && str_contains($value, "\0")) {
            $fail(__('The password contains an invalid character.'));
        }
    }
}
