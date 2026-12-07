<?php

namespace App\Http\Controllers\Api\V1\Relatorios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Relatorios\RelatorioRequest;
use App\Services\Relatorios\RelatoriosFinanceirosService;
use Illuminate\Http\JsonResponse;

/** /api/v1/relatorios-financeiros (relatoriosopenapi_1.yaml): faturação, cauções, taxas, reembolsos e perdas. */
class RelatoriosFinanceirosController extends Controller
{
    public function __construct(private readonly RelatoriosFinanceirosService $relatorios) {}

    public function index(RelatorioRequest $request): JsonResponse
    {
        return response()->json($this->relatorios->build($request->periodo('8_months'), $request->equipmentId()));
    }
}
