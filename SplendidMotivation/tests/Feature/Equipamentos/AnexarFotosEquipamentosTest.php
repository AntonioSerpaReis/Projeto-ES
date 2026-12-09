<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Equipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnexarFotosEquipamentosTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('media-library.disk_name'));

        $this->dir = storage_path('framework/testing/fotos-'.uniqid());
        File::ensureDirectoryExists($this->dir.'/coluna-teste');
        foreach (['1.jpg', '2.jpg'] as $name) {
            imagejpeg(imagecreatetruecolor(20, 20), $this->dir.'/coluna-teste/'.$name);
        }
        File::put($this->dir.'/coluna-teste/notas.txt', 'não é imagem');
        File::ensureDirectoryExists($this->dir.'/nao-existe');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_junta_as_fotos_ao_equipamento_com_o_mesmo_slug_sem_apagar_os_originais(): void
    {
        $equipment = Equipment::factory()->create(['slug' => 'coluna-teste']);

        $this->artisan('equipamentos:fotos', ['--path' => $this->dir])
            ->expectsOutputToContain('2 fotos adicionadas')
            ->assertSuccessful();

        $media = $equipment->fresh()->getMedia(Equipment::PHOTOS_COLLECTION);
        $this->assertCount(2, $media);
        $this->assertNotNull($equipment->fresh()->image_url);
        $this->assertFileExists($this->dir.'/coluna-teste/1.jpg');
    }

    public function test_nao_duplica_quando_corre_outra_vez_e_substitui_com_a_opcao(): void
    {
        $equipment = Equipment::factory()->create(['slug' => 'coluna-teste']);

        $this->artisan('equipamentos:fotos', ['--path' => $this->dir])->assertSuccessful();
        $this->artisan('equipamentos:fotos', ['--path' => $this->dir])
            ->expectsOutputToContain('já tem fotos')
            ->assertSuccessful();
        $this->assertCount(2, $equipment->fresh()->getMedia(Equipment::PHOTOS_COLLECTION));

        $this->artisan('equipamentos:fotos', ['--path' => $this->dir, '--substituir' => true])->assertSuccessful();
        $this->assertCount(2, $equipment->fresh()->getMedia(Equipment::PHOTOS_COLLECTION));
    }
}
