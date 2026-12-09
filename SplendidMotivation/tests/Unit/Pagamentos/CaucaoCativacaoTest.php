<?php

namespace Tests\Unit\Pagamentos;

use App\Services\Pagamentos\PagamentoService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Caução no cartão: uma cativação do Stripe não dura muito, por isso só se cativa já quando a reserva
 * começa até `deposit_hold_max_days` dias depois de hoje. Mais tarde que isso, o cartão fica guardado e
 * a caução é cativada `deposit_authorize_days_before` dias antes do início (job ManterCaucoesCartao).
 */
class CaucaoCativacaoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'pagamentos.stripe.deposit_hold_max_days' => 5,
            'pagamentos.stripe.deposit_authorize_days_before' => 2,
        ]);
        $this->travelTo(Carbon::parse('2026-12-09 10:00'));
    }

    /** @return array<string, array{string, string|null}> */
    public static function inicios(): array
    {
        return [
            'começa hoje: cativa já' => ['2026-12-09', null],
            'começa amanhã: cativa já' => ['2026-12-10', null],
            'no limite de 5 dias: cativa já' => ['2026-12-14', null],
            'a 6 dias: cativa 2 dias antes' => ['2026-12-15', '2026-12-13'],
            'a um mês: cativa 2 dias antes' => ['2027-01-09', '2027-01-07'],
            'a hora do início não conta' => ['2026-12-15 18:30', '2026-12-13'],
            'data já passada: cativa já' => ['2026-12-01', null],
        ];
    }

    #[DataProvider('inicios')]
    public function test_decides_when_the_deposit_is_authorized(string $start, ?string $authorizeOn): void
    {
        $this->assertSame($authorizeOn, PagamentoService::depositAuthorizeOn($start)?->toDateString());
    }

    public function test_without_a_start_date_authorizes_now(): void
    {
        $this->assertNull(PagamentoService::depositAuthorizeOn(null));
    }

    public function test_the_authorization_day_is_at_the_start_of_the_day(): void
    {
        $this->assertSame('2026-12-13 00:00:00', PagamentoService::depositAuthorizeOn('2026-12-15 18:30')?->format('Y-m-d H:i:s'));
    }

    public function test_limits_come_from_the_configuration(): void
    {
        config([
            'pagamentos.stripe.deposit_hold_max_days' => 7,
            'pagamentos.stripe.deposit_authorize_days_before' => 3,
        ]);

        $this->assertNull(PagamentoService::depositAuthorizeOn('2026-12-16'));                               // 7 dias: já
        $this->assertSame('2026-12-14', PagamentoService::depositAuthorizeOn('2026-12-17')?->toDateString()); // 8 dias: 3 antes
    }

    public function test_does_not_change_with_the_time_of_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 23:59'));

        $this->assertNull(PagamentoService::depositAuthorizeOn('2026-12-14'));
        $this->assertSame('2026-12-13', PagamentoService::depositAuthorizeOn('2026-12-15')?->toDateString());
    }
}
