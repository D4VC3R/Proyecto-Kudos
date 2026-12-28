<?php

namespace Database\Seeders;

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\MusicBrainzAlbumProvider;
use App\Catalog\Providers\TmdbMovieProvider;
use App\Catalog\Providers\TmdbTvProvider;
use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Database\Seeder;

/**
 * Crea o actualiza las cinco categorías, con el attribute_schema de sus proveedores.
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        // Sin portada: las que había eran fotos de terceros (carteles y capturas) sin licencia para
        // redistribuirlas, y el seeder se ejecuta en producción. El frontend pinta el icono de cada una.
        $rows = [
            [
                'name' => 'Películas',
                'slug' => 'peliculas',
                'description' => 'Estrenos, clásicos y joyas por descubrir: puntúa las que has visto, apunta las pendientes y mira qué opina la comunidad.',
                'image' => null,
                'icon' => 'clapperboard',
                'sort_order' => 1,
                'is_active' => true,
                'attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA,
            ],
            [
                'name' => 'Series',
                'slug' => 'series',
                'description' => 'De las que se ven de un tirón a las que duran temporadas: puntúa, apunta las siguientes y compara tu nota con la de la comunidad.',
                'image' => null,
                'icon' => 'tv',
                'sort_order' => 2,
                'is_active' => true,
                'attribute_schema' => TmdbTvProvider::ATTRIBUTE_SCHEMA,
            ],
            [
                'name' => 'Videojuegos',
                'slug' => 'videojuegos',
                'description' => 'Grandes sagas, indies y clásicos de todas las plataformas: puntúa los que has jugado, guarda los pendientes y mira el ranking.',
                'image' => null,
                'icon' => 'gamepad-2',
                'sort_order' => 3,
                'is_active' => true,
                'attribute_schema' => IgdbGameProvider::ATTRIBUTE_SCHEMA,
            ],
            [
                'name' => 'Destinos',
                'slug' => 'destinos',
                'description' => 'Ciudades y países de todo el mundo: puntúa los que conoces, guarda los que quieres visitar y descubre los favoritos de la comunidad.',
                'image' => null,
                'icon' => 'map-pin',
                'sort_order' => 4,
                'is_active' => true,
                'attribute_schema' => WikidataPlaceProvider::ATTRIBUTE_SCHEMA,
            ],
            [
                'name' => 'Música',
                'slug' => 'musica',
                'description' => 'Discos de siempre y novedades de todos los géneros: puntúa los que has escuchado, guarda los pendientes y descubre los favoritos de la comunidad.',
                'image' => null,
                'icon' => 'disc-3',
                'sort_order' => 5,
                // Sin títulos no se enseña: la activa el importador con el primero.
                'is_active' => Item::query()->whereRelation('category', 'slug', 'musica')->exists(),
                'attribute_schema' => MusicBrainzAlbumProvider::ATTRIBUTE_SCHEMA,
            ],
        ];

        foreach ($rows as $row) {
            Category::query()->updateOrCreate(['slug' => $row['slug']], $row);
        }
    }
}
