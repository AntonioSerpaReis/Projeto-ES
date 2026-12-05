<?php

namespace App\Contracts;

use App\Exceptions\Logistica\MapasUnavailableException;

/**
 * Rotas de carro e ordem ótima das entregas (OpenRouteService em app/Integrations/OpenRouteService;
 * falso nos testes). Pontos sempre como [latitude, longitude].
 */
interface RouteProvider
{
    /**
     * Melhor percurso entre dois pontos.
     *
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     * @return array{distance_m: float, duration_s: float, geometry: array<int, array{0: float, 1: float}>, steps: array<int, array{instruction: string, distance_m: float}>}
     *
     * @throws MapasUnavailableException
     */
    public function route(array $from, array $to): array;

    /**
     * Percurso de carro que passa pelos pontos pela ordem dada (ex.: armazém → paragens → armazém).
     * `legs` tem um troço por cada par de pontos consecutivos.
     *
     * @param  array<int, array{0: float, 1: float}>  $points
     * @return array{distance_m: float, duration_s: float, geometry: array<int, array{0: float, 1: float}>, legs: array<int, array{distance_m: float, duration_s: float, steps: array<int, array{instruction: string, distance_m: float}>}>}
     *
     * @throws MapasUnavailableException
     */
    public function routeVia(array $points): array;

    /**
     * Ordem ótima para visitar várias paragens a partir de um ponto (e voltar a ele).
     *
     * @param  array{0: float, 1: float}  $start
     * @param  array<int|string, array{0: float, 1: float}>  $stops  [id => [lat, lng]]
     * @return array{order: array<int, int|string>, duration_s: float}
     *
     * @throws MapasUnavailableException
     */
    public function optimize(array $start, array $stops): array;
}
