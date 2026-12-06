<?php

namespace App\Http\Controllers\Api\V1\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\MovimentosRequest;
use App\Services\Logistica\MovimentosService;
use Illuminate\Http\JsonResponse;

/** GET /api/v1/movimentos (logisticaopenapi_2.yaml): levantamentos e devoluções do dia. */
class MovimentosController extends Controller
{
    public function __construct(private readonly MovimentosService $movimentos) {}

    public function index(MovimentosRequest $request): JsonResponse
    {
        return response()->json($this->movimentos->day($request->day()));
    }
}
