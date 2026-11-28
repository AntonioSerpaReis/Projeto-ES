<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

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

        $categories = [
            'Som' => 'Colunas, mesas de mistura e microfones.',
            'Iluminação' => 'Projetores, moving heads e iluminação de ambiente.',
            'LED Walls' => 'Painéis LED para palcos e eventos.',
            'Mobiliário' => 'Mesas, cadeiras e balcões para eventos.',
            'Decoração' => 'Elementos decorativos e cenografia.',
        ];

        foreach ($categories as $name => $description) {
            $category = Category::create([
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $description,
                'is_visible' => true,
            ]);

            Equipment::factory(4)->for($category)->create();
        }
    }
}
