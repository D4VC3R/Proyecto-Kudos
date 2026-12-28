<?php

namespace App\Console\Commands\Catalog;

use App\Models\Item;
use App\Services\Media\MediaStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Retira las imágenes de un ítem porque lo pide su titular: borra los archivos y marca el ítem para que el refresco no las
 * vuelva a traer (DownloadItemImagesJob). La ficha sigue, con el marcador de su categoría en lugar de la portada.
 */
class WithdrawImagesCommand extends Command
{
    protected $signature = 'catalog:withdraw-images {item : ID del ítem: lo último de la URL de su ficha}';

    protected $description = 'Retira las imágenes de un ítem a petición de su titular, sin que el refresco las recupere';

    public function handle(MediaStorage $storage): int
    {
        $id = (string) $this->argument('item');
        $item = Str::isUuid($id) ? Item::query()->find($id) : null;

        if ($item === null) {
            $this->error("No existe el ítem '{$id}'.");

            return self::FAILURE;
        }

        $paths = $item->ownImagePaths((array) $item->images);
        $item->update(['images' => [], 'images_withdrawn_at' => now()]);

        foreach ($paths as $path) {
            $storage->delete($path);
        }

        $this->info("Retiradas las imágenes de «{$item->name}». El refresco no las volverá a descargar.");

        return self::SUCCESS;
    }
}
