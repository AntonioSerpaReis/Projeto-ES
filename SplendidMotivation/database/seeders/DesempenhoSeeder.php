<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Equipment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Volume para os testes de desempenho (tests/performance): o catálogo real (CatalogoSeeder) mais
 * PERF_EQUIPMENT equipamentos e PERF_RESERVATIONS reservas com 1 a 3 itens cada, para a ordenação por
 * popularidade e a disponibilidade por datas correrem sobre muitas linhas.
 *
 * Só numa base própria (ex.: DB_DATABASE=splendid_perf), nunca na de desenvolvimento.
 */
class DesempenhoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogoSeeder::class);

        $equipmentCount = (int) env('PERF_EQUIPMENT', 1000);
        $reservationCount = (int) env('PERF_RESERVATIONS', 5000);

        $categories = Category::all();
        $users = User::factory()->count(200)->create();

        Equipment::factory()->count($equipmentCount)->recycle($categories)->create();
        $equipment = Equipment::query()->pluck('id');

        // Em blocos: inserir 5000 reservas uma a uma demorava minutos.
        foreach (array_chunk(range(1, $reservationCount), 500) as $chunk) {
            $reservations = Reservation::factory()->count(count($chunk))->recycle($users)->make()
                ->map(fn (Reservation $r) => [...$r->getAttributes(), 'created_at' => now(), 'updated_at' => now()]);
            Reservation::insert($reservations->all());
        }

        $items = [];
        foreach (Reservation::query()->pluck('id') as $reservationId) {
            foreach ($equipment->random(random_int(1, 3)) as $equipmentId) {
                $items[] = [
                    ...ReservationItem::factory()->make(['reservation_id' => $reservationId, 'equipment_id' => $equipmentId])->getAttributes(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            if (count($items) >= 1000) {
                ReservationItem::insert($items);
                $items = [];
            }
        }
        ReservationItem::insert($items);
    }
}
