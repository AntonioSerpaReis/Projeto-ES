<?php

/*
|--------------------------------------------------------------------------
| Mapas e rotas de entrega (logisticaopenapi_2.yaml: /mapas/*)
|--------------------------------------------------------------------------
| Os fornecedores estão atrás de App\Contracts\GeocodingProvider e RouteProvider (app/Integrations),
| ligados no AppServiceProvider. As chaves ficam só no servidor.
*/

return [

    // Origem das rotas de entrega.
    'armazem' => [
        'nome' => env('MAPAS_ARMAZEM_NOME', 'Armazém Splendid Motivation'),
        'latitude' => (float) env('MAPAS_ARMAZEM_LAT', 37.756228),
        'longitude' => (float) env('MAPAS_ARMAZEM_LNG', -25.704707),
    ],

    // Nominatim (OpenStreetMap): moradas → coordenadas. Regras: máx. 1 pedido/s, User-Agent com contacto,
    // nada de pesquisa enquanto se escreve (o site só pesquisa ao carregar em Enter / Procurar).
    'geocoding' => [
        'base_url' => env('GEOCODING_BASE_URL', 'https://nominatim.openstreetmap.org'),
        'user_agent' => env('GEOCODING_USER_AGENT', 'SplendidMotivation/1.0'),
        'country_codes' => env('GEOCODING_COUNTRY_CODES', 'pt'),
        // Caixa dos Açores (lon/lat oeste, norte, este, sul).
        'viewbox' => env('GEOCODING_VIEWBOX', '-31.6,40.0,-24.7,36.8'),
        // true: só moradas dentro da caixa acima (as entregas são só nos Açores).
        'bounded' => (bool) env('GEOCODING_BOUNDED', true),
    ],

    // OpenRouteService (HeiGIT): rotas de carro e ordem ótima das entregas.
    'openrouteservice' => [
        'api_key' => env('OPENROUTESERVICE_API_KEY'),
        'base_url' => env('OPENROUTESERVICE_BASE_URL', 'https://api.heigit.org/openrouteservice'),
        'optimization_url' => env('OPENROUTESERVICE_OPTIMIZATION_URL', 'https://api.heigit.org/vroom/v0'),
        'profile' => env('OPENROUTESERVICE_PROFILE', 'driving-car'),
    ],

    // Painel do Staff: janela combinada com o cliente (a partir de scheduled_at) e tempo parado em cada
    // paragem (descarregar/carregar), usados para prever chegadas e no modo "mais curto, respeitando horários".
    'janela_horas' => (int) env('MAPAS_JANELA_HORAS', 2),
    'paragem_minutos' => (int) env('MAPAS_PARAGEM_MINUTOS', 15),

    // Segundos por pedido. Se falhar, o checkout continua (a rota é só informativa).
    'timeout' => (int) env('MAPAS_TIMEOUT', 10),

    // Cache das moradas e rotas (minutos): poupa a quota e respeita as regras do Nominatim.
    'cache_minutes' => (int) env('MAPAS_CACHE_MINUTES', 1440),

];
