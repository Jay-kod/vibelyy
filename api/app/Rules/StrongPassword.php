<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The password must be a string.');

            return;
        }

        $checks = [
            strlen($value) >= 12,
            preg_match('/[a-z]/', $value) === 1,
            preg_match('/[A-Z]/', $value) === 1,
            preg_match('/\d/', $value) === 1,
            preg_match('/[^A-Za-z0-9]/', $value) === 1,
        ];

        $strength = count(array_filter($checks)) * 20;

        if ($strength < 80) {
            $fail('The password must be at least 80% strong. Use 12 characters with lowercase, uppercase, a number, and a symbol.');
        }
    }
}
