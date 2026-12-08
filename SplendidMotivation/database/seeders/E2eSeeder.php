<?php

namespace Database\Seeders;

use App\Http\Controllers\Web\E2e\LoginController;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Dados dos testes E2E (Playwright), na base `splendid_e2e`:
 *
 *   docker compose exec app php artisan e2e:prepare
 *
 * Os utilizadores do login de teste (clientes, staff e admin, perfil completo), o catálogo de
 * demonstração e os levantamentos/devoluções do armazém de hoje. O ArmazemDemoSeeder reparte as
 * reservas pelos 3 primeiros clientes: `cliente`, `cliente-acerto` e `cliente-cancelar` (por isso o
 * `cliente-acerto` tem uma devolução para o acerto da caução).
 */
class E2eSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            'cliente' => ['name' => 'Cliente E2E', 'role' => 'user', 'nif' => '123456789'],
            'cliente-acerto' => ['name' => 'Cliente Acerto E2E', 'role' => 'user', 'nif' => '234567899'],
            'cliente-cancelar' => ['name' => 'Cliente Cancelar E2E', 'role' => 'user', 'nif' => '244567891'],
            'cliente-ia' => ['name' => 'Cliente IA E2E', 'role' => 'user', 'nif' => '254567894'],
            'staff' => ['name' => 'Staff E2E', 'role' => 'staff', 'nif' => '213456782'],
            'admin' => ['name' => 'Admin E2E', 'role' => 'admin', 'nif' => '223456781'],
        ];

        foreach ($users as $key => $data) {
            User::factory()->create($data + [
                'auth0_id' => "e2e|{$key}",
                'email' => LoginController::EMAILS[$key],
                'phone' => '+3519120000'.str_pad((string) array_search($key, array_keys($users), true), 2, '0', STR_PAD_LEFT),
                'notify_promotions' => false,
            ]);
        }

        $this->call([CatalogoSeeder::class, ArmazemDemoSeeder::class]);
    }
}
