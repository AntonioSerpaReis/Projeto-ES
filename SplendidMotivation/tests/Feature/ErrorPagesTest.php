<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_404_page_uses_site_layout(): void
    {
        $this->get('/pagina-que-nao-existe')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Erro')->where('status', 404));
    }

    public function test_403_page_for_insufficient_role(): void
    {
        Route::middleware(['web', 'role:admin'])->get('/_teste/so-admin', fn () => 'ok');

        $this->actingAs(User::factory()->create())
            ->get('/_teste/so-admin')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Erro')->where('status', 403));
    }

    public function test_500_page_is_styled_only_without_debug(): void
    {
        Route::middleware('web')->get('/_teste/rebenta', fn () => throw new \RuntimeException('falha'));

        config(['app.debug' => false]);
        $this->get('/_teste/rebenta')
            ->assertStatus(500)
            ->assertInertia(fn (Assert $page) => $page->component('Erro')->where('status', 500));

        config(['app.debug' => true]);
        $this->get('/_teste/rebenta')->assertStatus(500)->assertDontSee('"component":"Erro"', false);
    }

    public function test_api_errors_stay_json(): void
    {
        $this->get('/api/v1/nao-existe')->assertNotFound()->assertExactJson(['message' => 'Não encontrado.']);
    }
}
