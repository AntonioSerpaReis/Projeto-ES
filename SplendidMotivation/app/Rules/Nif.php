<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * NIF português: 9 dígitos com dígito de controlo (módulo 11).
 */
class Nif implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid((string) $value)) {
            $fail('O :attribute não é válido.');
        }
    }

    public static function isValid(string $nif): bool
    {
        if (! preg_match('/^\d{9}$/', $nif)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 8; $i++) {
            $sum += (int) $nif[$i] * (9 - $i);
        }

        $check = 11 - ($sum % 11);

        return ($check >= 10 ? 0 : $check) === (int) $nif[8];
    }
}
