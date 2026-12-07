<?php

namespace App\Http\Controllers\Web\Pagamentos;

use App\Http\Controllers\Controller;
use App\Models\DepositSettlement;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Support\Pagamentos\SettlementPresenter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin · Acertos da caução (sem frame no Figma; segue o Admin · Manutenção, 47:1440): danos para aprovar,
 * contestações para decidir e acertos a decorrer ou fechados. A decisão vai pela API
 * (POST /api/v1/admin/acertos/{id}/decisao).
 */
class AdminAcertosController extends Controller
{
    public function __construct(
        private readonly AcertoCaucaoService $acertos,
        private readonly SettlementPresenter $presenter,
    ) {}

    public function __invoke(Request $request): Response
    {
        $status = $request->validate([
            'status' => ['nullable', Rule::in([DepositSettlement::REVIEW, DepositSettlement::PROPOSED, DepositSettlement::DISPUTED, DepositSettlement::SETTLED])],
        ])['status'] ?? null;

        return Inertia::render('Admin/Acertos', [
            'settlements' => $this->acertos->forAdmin($status)
                ->map(fn (DepositSettlement $s) => $this->presenter->present($s, withClient: true))
                ->values()
                ->all(),
            'counts' => $this->acertos->countsByStatus(),
            'filters' => ['status' => $status ?? ''],
        ]);
    }
}
