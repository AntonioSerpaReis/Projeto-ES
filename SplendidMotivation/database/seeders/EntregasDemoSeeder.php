<?php

namespace Database\Seeders;

use App\Models\Delivery;
use App\Models\Equipment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Reservas\CarrinhoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Entregas e recolhas de demonstração para o painel do Staff (ecrãs 29 e 30), com moradas reais de São Miguel.
 *
 *   docker compose exec app php artisan db:seed --class=EntregasDemoSeeder
 *
 * Atribui as paragens ao staff mais recente (ou a SEED_STAFF_ID). Hoje há duas janelas (manhã e tarde) com
 * três paragens cada, criadas numa ordem que obriga a andar aos ziguezagues, para se ver a diferença entre
 * "por hora marcada", "mais curto (respeita horários)" e "mais curto (ignora horários)".
 * Pode correr várias vezes: apaga primeiro as paragens de demonstração anteriores.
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

            // [local, dias a partir de hoje, hora, tipo]
            $plan = [
                ['faja_baixo', 0, '09:00', Delivery::TYPE_COLLECTION], ['portas', 0, '09:00', Delivery::TYPE_DELIVERY], ['parque_urbano', 0, '09:00', Delivery::TYPE_DELIVERY],
                ['vila_franca', 0, '14:00', Delivery::TYPE_DELIVERY], ['ribeira_grande', 0, '14:00', Delivery::TYPE_COLLECTION], ['lagoa', 0, '14:00', Delivery::TYPE_DELIVERY],
                ['faja_baixo', 1, '10:00', Delivery::TYPE_DELIVERY], ['portas', 2, '09:00', Delivery::TYPE_DELIVERY], ['lagoa', 2, '15:00', Delivery::TYPE_COLLECTION],
            ];

            foreach ($plan as $i => [$place, $dayOffset, $time, $type]) {
                $this->createDelivery($staff, $client, $equipment[$i % $equipment->count()], self::PLACES[$place], $today->copy()->addDays($dayOffset), $time, $type);
            }
        });

        $this->command?->info("Entregas e recolhas de demonstração criadas para {$staff->email} (id {$staff->id}).");
    }

    private function createDelivery(User $staff, User $client, Equipment $equipment, array $place, Carbon $day, string $time, string $type): void
    {
        [$address, $postal, $city, $lat, $lng] = $place;
        $scheduled = Carbon::parse($day->toDateString().' '.$time, config('app.display_timezone'))->utc();
        $quantity = 2;
        $end = $day->copy()->addDay();
        $days = CarrinhoService::rentalDays($day, $end);
        $total = round((float) $equipment->daily_rate * $quantity * $days * 1.23 + (float) $equipment->security_deposit * $quantity, 2);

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
            'end_date' => $end->toDateString(),
        ]);

        Delivery::query()->create([
            'reservations_id' => $reservation->id,
            'staff_id' => $staff->id,
            'type' => $type,
            'is_delivered' => false,
            'address' => $address,
            'postal_code' => $postal,
            'city' => $city,
            'latitude' => $lat,
            'longitude' => $lng,
            'scheduled_at' => $scheduled,
            'completed_at' => null,
            'delivery_fee' => $type === Delivery::TYPE_DELIVERY ? 30 : 0,
            'notes' => 'Entrada pelo portão principal. '.self::MARK,
        ]);
    }
}
