<?php

namespace Tests\Unit\Utilizadores;

use App\Rules\Nif;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** NIF português: 9 dígitos, o último é o dígito de controlo (módulo 11; 10 ou 11 passam a 0). */
class NifTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function validos(): array
    {
        return [
            'pessoa singular' => ['123456789'],   // soma 156, resto 2 → 9
            'empresa' => ['501964843'],           // soma 184, resto 8 → 3
            'resto 0 dá 0' => ['100000010'],      // soma 11, resto 0 → 11 → 0
            'resto 1 dá 0' => ['100000100'],      // soma 12, resto 1 → 10 → 0
        ];
    }

    /** @return array<string, array{string}> */
    public static function invalidos(): array
    {
        return [
            'dígito de controlo errado' => ['123456788'],
            'resto 0 mas termina em 1' => ['100000011'],
            'oito dígitos' => ['12345678'],
            'dez dígitos' => ['1234567890'],
            'com letras' => ['12345678A'],
            'com espaços' => ['123 456 789'],
            'vazio' => [''],
        ];
    }

    #[DataProvider('validos')]
    public function test_accepts_valid_nifs(string $nif): void
    {
        $this->assertTrue(Nif::isValid($nif));
        $this->assertTrue(Validator::make(['nif' => $nif], ['nif' => [new Nif]])->passes());
    }

    #[DataProvider('invalidos')]
    public function test_rejects_invalid_nifs(string $nif): void
    {
        $this->assertFalse(Nif::isValid($nif));
    }

    public function test_wrong_length_and_wrong_check_digit_have_different_messages(): void
    {
        $tamanho = Validator::make(['nif' => '12345'], ['nif' => [new Nif]]);
        $controlo = Validator::make(['nif' => '123456788'], ['nif' => [new Nif]]);

        $this->assertStringContainsString('9 dígitos', $tamanho->errors()->first('nif'));
        $this->assertStringContainsString('não é válido', $controlo->errors()->first('nif'));
    }
}
