<?php

namespace App\Http\Requests\Utilizadores\Concerns;

/**
 * Normaliza NIF e telemóvel antes de validar (só os campos enviados):
 * NIF: fica só com os algarismos ("123.456.789", "PT 123 456 789", espaços não separáveis
 * de um texto copiado → "123456789"); telemóvel: "912 345 678" → "+351912345678", "00351..." → "+351...".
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
            $phone = preg_replace('/[\s\-().]+/', '', (string) $this->input('phone'));

            if (preg_match('/^[29]\d{8}$/', $phone)) {
                $phone = '+351'.$phone;
            } elseif (str_starts_with($phone, '00')) {
                $phone = '+'.substr($phone, 2);
            }

            $normalized['phone'] = $phone;
        }

        $this->merge($normalized);
    }
}
