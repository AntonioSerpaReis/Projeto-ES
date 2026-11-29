<?php

namespace App\Http\Controllers\Web\Equipamentos;

use App\Http\Controllers\Controller;
use App\Services\Equipamentos\CatalogHighlightsService;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página inicial (ecrã 1, Figma 2:11).
 */
class HomeController extends Controller
{
    public function __invoke(CatalogHighlightsService $highlights): Response
    {
        return Inertia::render('Publico/Home', [
            'categories' => $highlights->categories(),
            'featured' => $highlights->featured(),
        ]);
    }
}
