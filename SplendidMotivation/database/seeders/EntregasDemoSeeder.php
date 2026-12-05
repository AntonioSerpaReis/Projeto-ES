<?php

namespace Database\Seeders;

use App\Models\Delivery;
use App\Models\Equipment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Entregas de demonstração para o painel do Staff (ecrãs 29 e 30), com moradas reais de São Miguel.
 *
 *   docker compose exec app php artisan db:seed --class=EntregasDemoSeeder
 *
 * Atribui as entregas ao staff mais recente (ou a SEED_STAFF_ID). As horas estão de propósito numa
 * ordem má para se ver o caminho mais curto a reordenar as paragens. Pode correr várias vezes:
 * apaga primeiro as entregas de demonstração anteriores.
 */
class EntregasDemoSeeder extends Seeder
{
    private const MARK = '[demonstração]';

    /** [morada, código postal, localidade, latitude, longitude] (Nominatim). */
    private const PLACES = [
        'vila_franca' => ['Câmara Municipal de Vila Franca do Campo, Largo do Município', '9680-152', 'Vila Franca do Campo', 37.7151576, -25.4357442],
        'portas' => ['Portas da Cidade, Praça Gonçalo Velho Cabral', '9500-000', 'Ponta Delgada', 37.7395091, -25.6684646],
        'ribeira_grande' => ['Câmara Municipal da Ribeira Grande, Rua East Providence', '9600-555', 'Ribeira Grande', 37.8227728, -25.5205144],
        'parque_urbano' => ['Parque Urbano', '9500-000', 'Ponta Delgada', 37.7576194, -25.6608409],
        'lagoa' => ['Câmara Municipal de Lagoa, Travessa da Câmara', '9560-138', 'Lagoa', 37.744497, -25.5700613],
        'faja_baixo' => ['Largo da Igreja, Fajã de Baixo', '9500-451', 'Ponta Delgada', 37.7581176, -25.6489724],
    ];

    public function run(): void
    {
        $staff = User::query()->where('role', 'staff')
            ->when(env('SEED_STAFF_ID'), fn ($q, $id) => $q->whereKey($id))
            ->latest('id')->first();
        $client = User::query()->where('role', 'user')->oldest('id')->first();
        $equipment = Equipment::query()->where('is_active', true)->orderBy('id')->limit(4)->get();

        if ($staff === null || $client === null || $equipment->isEmpty()) {
            $this->command?->warn('São precisos um utilizador staff, um cliente e equipamentos (corre primeiro o DatabaseSeeder).');

            return;
        }

        DB::transaction(function () use ($staff, $client, $equipment) {
            $old = Delivery::query()->where('notes', 'like', '%'.self::MARK.'%')->pluck('reservations_id');
            Delivery::query()->whereIn('reservations_id', $old)->delete();
            ReservationItem::query()->whereIn('reservation_id', $old)->delete();
            Reservation::query()->whereKey($old)->delete();

            $today = now(config('app.display_timezone'))->startOfDay();

            // Hoje, por hora marcada: Vila Franca → Portas → Ribeira Grande → Parque Urbano → Lagoa (ordem má de propósito).
            $plan = [
                ['vila_franca', 0, '09:00'], ['portas', 0, '11:00'], ['ribeira_grande', 0, '13:00'],
                ['parque_urbano', 0, '15:00'], ['lagoa', 0, '17:00'],
                ['faja_baixo', 1, '10:00'], ['portas', 2, '09:00'], ['lagoa', 2, '15:00'],
            ];

            foreach ($plan as $i => [$place, $dayOffset, $time]) {
                $this->createDelivery($staff, $client, $equipment[$i % $equipment->count()], self::PLACES[$place], $today->copy()->addDays($dayOffset), $time);
            }
        });

        $this->command?->info("Entregas de demonstração criadas para {$staff->email} (id {$staff->id}).");
    }

    private function createDelivery(User $staff, User $client, Equipment $equipment, array $place, Carbon $day, string $time): void
    {
        [$address, $postal, $city, $lat, $lng] = $place;
        $scheduled = Carbon::parse($day->toDateString().' '.$time, config('app.display_timezone'))->utc();
        $quantity = 2;
        $total = round((float) $equipment->daily_rate * $quantity * 1.23 + (float) $equipment->security_deposit * $quantity, 2);

        $reservation = Reservation::query()->create([
            'user_id' => $client->id,
            'total_amount' => $total,
            'status' => 'confirmed',
            'delivery_method' => 'delivery',
            'pickup_datetime' => null,
            'delivery_address' => "{$address}, {$postal} {$city}",
            'expires_at' => null,
        ]);

        ReservationItem::query()->create([
            'reservation_id' => $reservation->id,
            'equipment_id' => $equipment->id,
            'quantity' => $quantity,
            'price_per_day' => $equipment->daily_rate,
            'start_date' => $day->toDateString(),
            'end_date' => $day->copy()->addDay()->toDateString(),
        ]);

        Delivery::query()->create([
            'reservations_id' => $reservation->id,
            'staff_id' => $staff->id,
            'is_delivered' => false,
            'address' => $address,
            'postal_code' => $postal,
            'city' => $city,
            'latitude' => $lat,
            'longitude' => $lng,
            'scheduled_at' => $scheduled,
            'completed_at' => null,
            'delivery_fee' => 30,
            'notes' => 'Entrada pelo portão principal. '.self::MARK,
        ]);
    }
}
