<?php

namespace Tests\Feature\Equipamentos;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogoPageTest extends TestCase
{
    public function test_catalogo_is_public_and_lists_equipment(): void
    {
        $this->get('/catalogo')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Publico/Catalogo')
                ->has('categories', 7)
                ->has('equipment', 9)
                ->where('equipment.0.name', 'Coluna Line Array 2000W')
                ->where('equipment.0.daily_rate', 120));
    }

    public function test_detalhe_shows_equipment_and_related(): void
    {
        $this->get('/catalogo/coluna-line-array-2000w')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Publico/EquipamentoDetalhe')
                ->where('equipment.slug', 'coluna-line-array-2000w')
                ->has('equipment.specs', 7)
                ->has('related', 3));
    }

    public function test_detalhe_unknown_equipment_is_404(): void
    {
        $this->get('/catalogo/nao-existe')->assertNotFound();
    }
}
