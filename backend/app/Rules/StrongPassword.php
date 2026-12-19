<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Long enough, not too long, and not easy to guess (the username itself, or one character repeated). */
class StrongPassword implements ValidationRule
{
    public function __construct(private ?string $username = null) {}

    public static function check(string $password, ?string $username = null): ?string
    {
        $min = config('management.password_min_length');
        if (mb_strlen($password) < $min) {
            return "Password must be at least $min characters";
        }
        if (mb_strlen($password) > 128) {
            return 'Password is too long';
        }
        if ($username !== null && $username !== '' && str_contains(mb_strtolower($password), mb_strtolower($username))) {
            return 'Password must not contain the username';
        }
        if (preg_match('/^(.)\1+$/u', $password)) {
            return 'Password is too easy to guess';
        }

        return null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($error = self::check((string) $value, $this->username)) {
            $fail($error);
        }
    }
}
