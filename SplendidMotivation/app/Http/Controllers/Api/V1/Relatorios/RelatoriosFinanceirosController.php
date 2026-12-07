<?php

namespace App\Http\Controllers\Api\V1\Relatorios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Relatorios\RelatorioRequest;
use App\Services\Relatorios\ExportacaoService;
use App\Services\Relatorios\RelatoriosFinanceirosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** /api/v1/relatorios-financeiros (relatoriosopenapi_1.yaml): faturação, cauções, taxas, reembolsos e perdas. */
class RelatoriosFinanceirosController extends Controller
{
    public function __construct(
        private readonly RelatoriosFinanceirosService $relatorios,
        private readonly ExportacaoService $exportacao,
    ) {}

    public function index(RelatorioRequest $request): JsonResponse
    {
        return response()->json($this->relatorios->build($request->periodo('8_months'), $request->equipmentId()));
    }

    public function csv(RelatorioRequest $request): Response
    {
        $report = $this->relatorios->build($request->periodo('8_months'), $request->equipmentId());

        return response($this->exportacao->csv($report), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.ExportacaoService::filename($report, 'csv').'"',
        ]);
    }

    public function pdf(RelatorioRequest $request): Response
    {
        $report = $this->relatorios->build($request->periodo('8_months'), $request->equipmentId());

        return response($this->exportacao->pdf($report), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.ExportacaoService::filename($report, 'pdf').'"',
        ]);
    }
}
