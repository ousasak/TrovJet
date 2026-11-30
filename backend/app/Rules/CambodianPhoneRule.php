<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CambodianPhoneRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be a valid Cambodian phone number.');

            return;
        }

        $normalized = preg_replace('/[\s\-().]+/', '', $value) ?? '';

        if (! preg_match('/^(?:\+?855|0)[1-9]\d{7,8}$/', $normalized)) {
            $fail('The :attribute must be a valid Cambodian phone number.');
        }
    }
}
