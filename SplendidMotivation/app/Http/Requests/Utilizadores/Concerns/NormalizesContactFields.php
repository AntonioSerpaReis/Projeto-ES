<?php

namespace App\Http\Requests\Utilizadores\Concerns;

use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Normaliza NIF e telemóvel antes de validar (só os campos enviados):
 * NIF: fica só com os algarismos ("123.456.789", "PT 123 456 789", espaços não separáveis
 * de um texto copiado → "123456789"); telemóvel: formato internacional E.164 de qualquer país
 * ("+44 7400 123456" → "+447400123456", "0034..." → "+34..."; sem indicativo assume Portugal).
 */
trait NormalizesContactFields
{
    protected function normalizeContactFields(): void
    {
        $normalized = [];

        if ($this->has('nif') && $this->input('nif') !== null) {
            $normalized['nif'] = preg_replace('/\D+/u', '', (string) $this->input('nif'));
        }

        if ($this->has('phone') && $this->input('phone') !== null) {
            $normalized['phone'] = $this->normalizePhone((string) $this->input('phone'));
        }

        $this->merge($normalized);
    }

    /**
     * Telemóvel em formato internacional E.164 ("+351912345678"), para guardar sempre igual e
     * a verificação de "já usado" comparar números iguais. Sem indicativo, assume Portugal.
     * Se não for interpretável, devolve-o limpo e a regra Phone recusa-o.
     */
    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s\-().]+/u', '', $phone);

        if (str_starts_with($phone, '00')) {
            $phone = '+'.substr($phone, 2);
        }

        try {
            $number = str_starts_with($phone, '+') ? new PhoneNumber($phone) : new PhoneNumber($phone, 'PT');

            return $number->isValid() ? $number->formatE164() : $phone;
        } catch (Throwable) {
            return $phone;
        }
    }
}
