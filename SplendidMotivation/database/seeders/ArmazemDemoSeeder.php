<?php

namespace Database\Seeders;

use App\Models\Bill;
use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Models\Equipment;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Pagamentos\FaturaService;
use App\Services\Reservas\CarrinhoService;
use App\Services\Reservas\CheckoutService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Levantamentos e devoluções de demonstração para o armazém (ecrãs 25, 26 e 27).
 *
 *   docker compose exec app php artisan db:seed --class=ArmazemDemoSeeder
 *
 * Hoje: dois levantamentos por fazer e um já feito; uma devolução no dia, uma em atraso e uma amanhã.
 * A caução é "paga por Multibanco" (referência fictícia), por isso registar a devolução não fala com o
 * Stripe: o reembolso fica `pending`. Pode correr várias vezes: apaga primeiro os dados anteriores.
 */
class ArmazemDemoSeeder extends Seeder
{
    private const REFERENCE = 'demo-armazem';

    public function run(): void
    {
        $staff = User::query()->where('role', 'staff')
            ->when(env('SEED_STAFF_ID'), fn ($q, $id) => $q->whereKey($id))
            ->latest('id')->first();
        $clients = User::query()->where('role', 'user')->orderBy('id')->limit(3)->get();
        $equipment = Equipment::query()->where('is_active', true)->orderBy('id')->limit(6)->get();

        if ($staff === null || $clients->isEmpty() || $equipment->count() < 2) {
            $this->command?->warn('São precisos um utilizador staff, um cliente e equipamentos (corre primeiro o DatabaseSeeder).');

            return;
        }

        DB::transaction(function () use ($staff, $clients, $equipment) {
            $this->clean();

            $today = now(config('app.display_timezone'))->startOfDay();
            $client = fn (int $i) => $clients[$i % $clients->count()];
            $items = fn (int $i) => [[$equipment[$i % $equipment->count()], 2], [$equipment[($i + 1) % $equipment->count()], 1]];

            // Levantamentos de hoje: dois por fazer e um já feito.
            $this->reservation($client(0), $items(0), 'confirmed', $today, $today->copy()->addDays(3), '10:30');
            $this->reservation($client(1), $items(2), 'confirmed', $today, $today->copy()->addDays(2), '15:00');
            $done = $this->reservation($client(2), $items(4), 'in_progress', $today, $today->copy()->addDays(1), '09:00');
            $this->rental($staff, $done, $today->copy()->setTime(9, 5));

            // Devoluções: no dia, em atraso (2 dias) e amanhã.
            foreach ([[-3, 0], [-6, -2], [-2, 1]] as $i => [$start, $end]) {
                $reservation = $this->reservation($client($i), $items($i + 1), 'in_progress', $today->copy()->addDays($start), $today->copy()->addDays($end), '10:00');
                $this->rental($staff, $reservation, $today->copy()->addDays($start)->setTime(10, 10));
            }
        });

        $this->command?->info("Levantamentos e devoluções de demonstração criados (staff {$staff->email}).");
    }

    /** Apaga as reservas de demonstração anteriores (e o que delas depende). */
    private function clean(): void
    {
        $ids = Payment::query()->where('transaction_reference', self::REFERENCE)->pluck('reservations_id')->unique()->values();
        $rentals = Rental::query()->whereIn('reservation_id', $ids)->pluck('id');
        $devolutions = Devolution::query()->whereIn('rental_id', $rentals)->pluck('id');

        DevolutionItem::query()->whereIn('devolutions_id', $devolutions)->get()->each->delete(); // apaga também as fotografias
        Devolution::query()->whereKey($devolutions)->delete();
        Rental::query()->whereKey($rentals)->delete();
        Notification::query()->whereIn('reservations_id', $ids)->delete();
        Bill::query()->whereIn('reservations_id', $ids)->delete();
        Payment::query()->whereIn('reservations_id', $ids)->delete();
        ReservationItem::query()->whereIn('reservation_id', $ids)->delete();
        Reservation::query()->whereKey($ids)->delete();
    }

    /** @param  array<int, array{0: Equipment, 1: int}>  $items */
    private function reservation(User $client, array $items, string $status, Carbon $start, Carbon $end, string $pickupTime): Reservation
    {
        $days = CarrinhoService::rentalDays($start, $end);
        $rental = collect($items)->sum(fn ($i) => (float) $i[0]->daily_rate * $i[1] * $days);
        $deposit = round((float) collect($items)->sum(fn ($i) => (float) $i[0]->security_deposit * $i[1]), 2);

        $reservation = Reservation::query()->create([
            'user_id' => $client->id,
            'total_amount' => round($rental * 1.23 + $deposit, 2),
            'status' => $status,
            'delivery_method' => 'pickup',
            'pickup_datetime' => Carbon::parse($start->toDateString().' '.$pickupTime, config('app.display_timezone'))->utc(),
            'delivery_address' => null,
            'expires_at' => null,
        ]);

        foreach ($items as [$equipment, $quantity]) {
            ReservationItem::query()->create([
                'reservation_id' => $reservation->id,
                'equipment_id' => $equipment->id,
                'quantity' => $quantity,
                'price_per_day' => $equipment->daily_rate,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ]);
        }

        foreach (['payment' => round($rental * 1.23, 2), 'deposit' => max($deposit, 50)] as $type => $amount) {
            Payment::query()->create([
                'reservations_id' => $reservation->id,
                'type' => $type,
                'amount' => $amount,
                'status' => 'completed',
                'payment_method' => 'reference',
                'transaction_reference' => self::REFERENCE,
            ]);
        }

        // Paga, por isso tem fatura (como no fluxo real, emitida quando o pagamento é confirmado).
        app(FaturaService::class)->issueForReservation($reservation->id, app(CheckoutService::class)->financialSummaryForId($reservation->id));

        return $reservation;
    }

    private function rental(User $staff, Reservation $reservation, Carbon $at): void
    {
        Rental::query()->create([
            'staff_id' => $staff->id,
            'reservation_id' => $reservation->id,
            'picked_up_at' => $at->copy()->utc(),
            'status' => 'active',
            'id_document_type' => 'cc',
            'id_document_number' => '12345678 9 ZZ1',
            'pickup_notes' => 'Acessórios entregues. [demonstração]',
        ]);
    }
}
