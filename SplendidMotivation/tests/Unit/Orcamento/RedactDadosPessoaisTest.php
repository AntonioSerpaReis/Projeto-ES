<?php

namespace Tests\Unit\Orcamento;

use App\Services\Orcamento\AssistenteOrcamentoService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * RGPD: nunca se enviam dados pessoais ao LLM. Emails, telefones e NIFs saem da mensagem;
 * o que o assistente precisa para o orçamento (preços, quantidades, datas) fica.
 */
class RedactDadosPessoaisTest extends TestCase
{
    private const REMOVIDO = '[dado removido]';

    /** @return array<string, array{string, string}> */
    public static function dadosPessoais(): array
    {
        return [
            'email' => ['escreve para joao.silva@exemplo.pt', 'escreve para [dado removido]'],
            'email com maiúsculas e +' => ['Joao+Eventos@Empresa.COM.pt', '[dado removido]'],
            'telemóvel seguido' => ['liga 912345678', 'liga [dado removido]'],
            'telemóvel com espaços' => ['liga 912 345 678', 'liga [dado removido]'],
            'telemóvel com hífenes' => ['liga 912-345-678', 'liga [dado removido]'],
            'telemóvel com indicativo' => ['liga +351 912 345 678', 'liga [dado removido]'],
            'telefone fixo' => ['fixo 296 123 456', 'fixo [dado removido]'],
            'NIF' => ['NIF 501964843', 'NIF [dado removido]'],
            'NIF no fim da frase' => ['o meu NIF é 123456789.', 'o meu NIF é [dado removido].'],
            'NIF entre parênteses' => ['(123456789)', '([dado removido])'],
            'vários dados' => [
                'Sou o João, 912345678, joao@mail.pt, NIF 501964843',
                'Sou o João, [dado removido], [dado removido], NIF [dado removido]',
            ],
        ];
    }

    /** @return array<string, array{string}> */
    public static function dadosDoOrcamento(): array
    {
        return [
            'preço com milhares' => ['orçamento de 1.500,50 €'],
            'preço sem separador' => ['tenho 1500 euros'],
            'valor grande' => ['até 12.000.000,00 €'],
            'quantidades' => ['4 colunas, 2 microfones e 300 cadeiras para 200 pessoas'],
            'data ISO' => ['no dia 2026-12-10'],
            'duas datas ISO' => ['de 2026-12-10 2026-12-13'],
            'intervalo ISO com hífen' => ['2026-12-10 - 2026-12-13'],
            'datas portuguesas' => ['de 10/12/2026 a 13/12/2026'],
            'horas' => ['das 18:00 às 23:30'],
            'oito algarismos' => ['referência 12345678'],
        ];
    }

    #[DataProvider('dadosPessoais')]
    public function test_removes_personal_data(string $text, string $expected): void
    {
        $this->assertSame($expected, AssistenteOrcamentoService::redact($text));
    }

    #[DataProvider('dadosDoOrcamento')]
    public function test_keeps_what_the_quote_needs(string $text): void
    {
        $this->assertSame($text, AssistenteOrcamentoService::redact($text));
    }

    public function test_a_phone_next_to_a_date_is_still_removed(): void
    {
        $this->assertSame(
            'evento a 2026-12-10, liga [dado removido]',
            AssistenteOrcamentoService::redact('evento a 2026-12-10, liga 912 345 678'),
        );
        $this->assertSame(
            '2026-12-10 [dado removido]',
            AssistenteOrcamentoService::redact('2026-12-10 912345678'),
        );
    }

    public function test_text_without_personal_data_is_unchanged(): void
    {
        $text = 'Preciso de som e luz para um casamento no exterior.';

        $this->assertSame($text, AssistenteOrcamentoService::redact($text));
        $this->assertStringNotContainsString(self::REMOVIDO, AssistenteOrcamentoService::redact(''));
    }
}
