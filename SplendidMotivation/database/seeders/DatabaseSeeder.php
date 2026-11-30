<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Dados de desenvolvimento: um utilizador por papel e o catálogo base.
     */
    public function run(): void
    {
        User::factory()->admin()->create([
            'name' => 'Admin Splendid',
            'email' => 'admin@example.com',
        ]);

        User::factory()->staff()->create([
            'name' => 'Staff Splendid',
            'email' => 'staff@example.com',
        ]);

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->call(CatalogoSeeder::class);
    }
}
