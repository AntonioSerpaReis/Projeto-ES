<?php

namespace App\Console\Commands;

use App\Models\Equipment;
use App\Services\Equipamentos\CatalogoService;
use Illuminate\Console\Command;

/**
 * Junta as fotos de demonstração (database/seeders/fotos/<slug>/*.jpg) aos equipamentos do catálogo
 * com esse slug. Só mexe nos que ainda não têm fotos, por isso pode correr mais do que uma vez.
 * Usa o disco das fotos configurado (MinIO em local, S3 em produção). Créditos em CREDITOS.md.
 */
class AnexarFotosEquipamentos extends Command
{
    protected $signature = 'equipamentos:fotos
        {--path= : Pasta com uma subpasta por slug (por omissão, database/seeders/fotos)}
        {--substituir : Apaga as fotos que o equipamento já tem e põe estas}';

    protected $description = 'Junta as fotos de demonstração aos equipamentos do catálogo que ainda não têm fotos';

    public function handle(CatalogoService $catalogo): int
    {
        $base = $this->option('path') ?: database_path('seeders/fotos');
        $folders = glob(rtrim($base, '/').'/*', GLOB_ONLYDIR) ?: [];

        if ($folders === []) {
            $this->warn("Não há pastas de fotos em {$base}.");

            return self::SUCCESS;
        }

        $added = 0;
        foreach ($folders as $folder) {
            $slug = basename($folder);
            $equipment = Equipment::query()->where('slug', $slug)->first();

            if (! $equipment) {
                $this->line("  {$slug}: não existe no catálogo, ignorado.");

                continue;
            }

            if ($equipment->getMedia(Equipment::PHOTOS_COLLECTION)->isNotEmpty()) {
                if (! $this->option('substituir')) {
                    $this->line("  {$slug}: já tem fotos, ignorado.");

                    continue;
                }
                $equipment->clearMediaCollection(Equipment::PHOTOS_COLLECTION);
            }

            $files = array_values(array_filter(
                glob($folder.'/*') ?: [],
                fn (string $f) => in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true),
            ));
            sort($files);
            if ($files === []) {
                continue;
            }

            $catalogo->addPhotoFiles($equipment, $files);
            $added += count($files);
            $this->info("  {$slug}: ".count($files).' fotos.');
        }

        $this->info("{$added} fotos adicionadas.");

        return self::SUCCESS;
    }
}
